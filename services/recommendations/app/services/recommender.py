import logging

import numpy as np

from app.services.model_store import model_store

logger = logging.getLogger(__name__)


def get_user_recommendations(customer_id: int, n: int = 10) -> dict:
    """Get personalized recommendations for a user.

    Returns dict with 'product_ids' and 'source' keys.
    Falls back to popular items if user is unknown.
    """
    if not model_store.is_loaded:
        return {"product_ids": _get_popular(n), "source": "popular"}

    mappings = model_store.mappings
    user_to_idx = mappings["user_to_idx"]

    if customer_id not in user_to_idx:
        logger.info(f"Unknown user {customer_id}, returning popular items")
        return {"product_ids": _get_popular(n), "source": "popular"}

    user_idx = user_to_idx[customer_id]
    n_items = len(mappings["product_ids"])

    # Score all items for this user
    scores = model_store.model.predict(
        user_ids=user_idx,
        item_ids=np.arange(n_items),
        item_features=model_store.item_features,
    )

    # Get top-N item indices (excluding items user already interacted with would be
    # ideal, but LightFM handles this naturally by ranking novel items higher with WARP)
    top_indices = np.argsort(-scores)[:n]

    product_ids = [mappings["product_ids"][idx] for idx in top_indices]
    return {"product_ids": product_ids, "source": "lightfm"}


def get_similar_items(product_id: int, n: int = 8) -> dict:
    """Get similar items based on LightFM item embeddings.

    Returns dict with 'product_ids' and 'source' keys.
    Falls back to popular items if product is unknown.
    """
    if not model_store.is_loaded:
        return {"product_ids": _get_popular(n), "source": "popular"}

    mappings = model_store.mappings
    product_to_idx = mappings["product_to_idx"]

    if product_id not in product_to_idx:
        logger.info(f"Unknown product {product_id}, returning popular items")
        return {"product_ids": _get_popular(n), "source": "popular"}

    item_idx = product_to_idx[product_id]

    # Get item embeddings (biases + latent factors)
    item_embeddings = model_store.model.get_item_representations(
        features=model_store.item_features
    )
    # item_embeddings is a tuple: (biases, embedding_matrix)
    _, embedding_matrix = item_embeddings

    target = embedding_matrix[item_idx]
    # Compute cosine similarity
    norms = np.linalg.norm(embedding_matrix, axis=1)
    norms[norms == 0] = 1e-10  # avoid division by zero
    similarities = embedding_matrix @ target / (norms * np.linalg.norm(target) + 1e-10)

    # Exclude the item itself
    similarities[item_idx] = -np.inf

    top_indices = np.argsort(-similarities)[:n]
    product_ids = [mappings["product_ids"][idx] for idx in top_indices]
    return {"product_ids": product_ids, "source": "lightfm"}


def get_popular_items(n: int = 10) -> dict:
    """Get globally popular items."""
    return {"product_ids": _get_popular(n), "source": "popular"}


def _get_popular(n: int) -> list[int]:
    """Get popular items from metadata, or empty list if no model."""
    if model_store.metadata and "popular_items" in model_store.metadata:
        return model_store.metadata["popular_items"][:n]
    return []
