import tempfile

from lightfm import LightFM

from app.services.model_store import ModelStore, model_store
from app.services.recommender import get_popular_items, get_similar_items, get_user_recommendations
from app.services.trainer import _build_interaction_matrix, _build_item_features, _build_mappings


def _train_test_model(sample_interactions, sample_products, tmpdir):
    """Helper: train a small model and load it into the global model_store."""
    mappings = _build_mappings(sample_interactions, sample_products)
    matrix = _build_interaction_matrix(sample_interactions, mappings)
    item_features = _build_item_features(sample_products, mappings)
    popular = [10, 30, 20, 40, 50]

    model = LightFM(no_components=10, loss="warp")
    model.fit(matrix, item_features=item_features, epochs=10)

    store = ModelStore(model_dir=tmpdir)
    store.save(model, mappings, item_features, {"popular_items": popular})

    # Replace global store for tests
    model_store._model = store._model
    model_store._mappings = store._mappings
    model_store._item_features = store._item_features
    model_store._metadata = store._metadata


def test_user_recommendations_returns_product_ids(sample_interactions, sample_products):
    with tempfile.TemporaryDirectory() as tmpdir:
        _train_test_model(sample_interactions, sample_products, tmpdir)

        result = get_user_recommendations(customer_id=1, n=3)
        assert "product_ids" in result
        assert "source" in result
        assert result["source"] == "lightfm"
        assert len(result["product_ids"]) == 3
        assert all(isinstance(pid, int) for pid in result["product_ids"])


def test_unknown_user_falls_back_to_popular(sample_interactions, sample_products):
    with tempfile.TemporaryDirectory() as tmpdir:
        _train_test_model(sample_interactions, sample_products, tmpdir)

        result = get_user_recommendations(customer_id=9999, n=3)
        assert result["source"] == "popular"
        assert len(result["product_ids"]) == 3


def test_similar_items_returns_product_ids(sample_interactions, sample_products):
    with tempfile.TemporaryDirectory() as tmpdir:
        _train_test_model(sample_interactions, sample_products, tmpdir)

        result = get_similar_items(product_id=10, n=3)
        assert result["source"] == "lightfm"
        assert len(result["product_ids"]) == 3
        assert 10 not in result["product_ids"]  # Exclude self


def test_unknown_product_falls_back_to_popular(sample_interactions, sample_products):
    with tempfile.TemporaryDirectory() as tmpdir:
        _train_test_model(sample_interactions, sample_products, tmpdir)

        result = get_similar_items(product_id=9999, n=3)
        assert result["source"] == "popular"


def test_popular_items(sample_interactions, sample_products):
    with tempfile.TemporaryDirectory() as tmpdir:
        _train_test_model(sample_interactions, sample_products, tmpdir)

        result = get_popular_items(n=5)
        assert result["source"] == "popular"
        assert result["product_ids"] == [10, 30, 20, 40, 50]


def test_no_model_returns_empty(tmp_path):
    # Blanking the private fields is not enough: every ModelStore property lazily
    # reloads from model_dir, so a trained model left on the volume by an earlier
    # test (or by the running service) would be pulled straight back in. Point the
    # store at an empty directory for the duration of the test.
    original_dir = model_store.model_dir
    model_store.model_dir = str(tmp_path)
    model_store._model = None
    model_store._mappings = None
    model_store._item_features = None
    model_store._metadata = None

    try:
        result = get_user_recommendations(customer_id=1, n=5)
    finally:
        model_store.model_dir = original_dir
    assert result["source"] == "popular"
    assert result["product_ids"] == []
