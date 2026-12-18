import tempfile

from app.services.model_store import ModelStore
from app.services.trainer import (
    _build_interaction_matrix,
    _build_item_features,
    _build_mappings,
    _compute_popular_items,
)


def test_build_mappings(sample_interactions, sample_products):
    mappings = _build_mappings(sample_interactions, sample_products)
    assert set(mappings["user_ids"]) == {1, 2, 3}
    assert set(mappings["product_ids"]) == {10, 20, 30, 40, 50}
    assert set(mappings["category_ids"]) == {1, 2, 3}
    assert mappings["user_to_idx"][1] == 0
    assert mappings["product_to_idx"][10] == 0


def test_build_interaction_matrix(sample_interactions, sample_products):
    mappings = _build_mappings(sample_interactions, sample_products)
    matrix = _build_interaction_matrix(sample_interactions, mappings)
    assert matrix.shape == (3, 5)  # 3 users, 5 products
    assert matrix.nnz == 9  # 9 interactions


def test_build_item_features(sample_interactions, sample_products):
    mappings = _build_mappings(sample_interactions, sample_products)
    features = _build_item_features(sample_products, mappings)
    assert features is not None
    # n_items (5) + n_categories (3) = 8 features
    assert features.shape == (5, 8)


def test_compute_popular_items(sample_interactions):
    popular = _compute_popular_items(sample_interactions, top_n=3)
    assert len(popular) == 3
    # Product 10 has weight 5.0 + 4.0 = 9.0 (highest)
    assert popular[0] == 10


def test_model_save_and_load(sample_interactions, sample_products):
    from lightfm import LightFM

    mappings = _build_mappings(sample_interactions, sample_products)
    matrix = _build_interaction_matrix(sample_interactions, mappings)
    item_features = _build_item_features(sample_products, mappings)

    model = LightFM(no_components=10, loss="warp")
    model.fit(matrix, item_features=item_features, epochs=5)

    with tempfile.TemporaryDirectory() as tmpdir:
        store = ModelStore(model_dir=tmpdir)
        store.save(model, mappings, item_features, {"popular_items": [10, 30]})
        assert store.is_loaded
        assert store.last_trained_at is not None

        # Reload from disk
        store2 = ModelStore(model_dir=tmpdir)
        assert not store2.is_loaded
        store2.reload()
        assert store2.is_loaded
        assert store2.mappings["user_ids"] == mappings["user_ids"]
        assert store2.metadata["popular_items"] == [10, 30]
