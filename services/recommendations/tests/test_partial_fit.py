from unittest.mock import MagicMock, patch

import pytest

pytest.importorskip("lightfm", reason="lightfm not installed locally")

from app.services.trainer import partial_fit_from_buffer


class TestPartialFitFromBuffer:
    """Test the threshold-triggered partial fit logic."""

    @patch("app.services.trainer.interaction_buffer")
    def test_returns_none_when_buffer_empty(self, mock_buffer):
        mock_buffer.drain.return_value = []
        result = partial_fit_from_buffer()
        assert result is None

    @patch("app.services.trainer.train_model")
    @patch("app.services.trainer.model_store")
    @patch("app.services.trainer.interaction_buffer")
    def test_falls_back_to_full_retrain_when_no_model(
        self, mock_buffer, mock_store, mock_train
    ):
        mock_buffer.drain.return_value = [
            {"customer_id": 1, "product_id": 10, "weight": 1.0},
        ]
        mock_store.is_loaded = False
        mock_train.return_value = {"mode": "full", "n_users": 5}

        result = partial_fit_from_buffer()
        mock_train.assert_called_once()
        assert result["mode"] == "full"

    @patch("app.services.trainer.train_model")
    @patch("app.services.trainer.model_store")
    @patch("app.services.trainer.interaction_buffer")
    def test_falls_back_to_full_retrain_on_new_user(
        self, mock_buffer, mock_store, mock_train
    ):
        mock_buffer.drain.return_value = [
            {"customer_id": 999, "product_id": 10, "weight": 1.0},
        ]
        mock_store.is_loaded = True
        mock_store.mappings = {
            "user_to_idx": {1: 0, 2: 1},
            "product_to_idx": {10: 0, 20: 1},
        }
        mock_train.return_value = {"mode": "full"}

        result = partial_fit_from_buffer()
        mock_train.assert_called_once()
        assert result["mode"] == "full"

    @patch("app.services.trainer.train_model")
    @patch("app.services.trainer.model_store")
    @patch("app.services.trainer.interaction_buffer")
    def test_falls_back_to_full_retrain_on_new_product(
        self, mock_buffer, mock_store, mock_train
    ):
        mock_buffer.drain.return_value = [
            {"customer_id": 1, "product_id": 999, "weight": 3.0},
        ]
        mock_store.is_loaded = True
        mock_store.mappings = {
            "user_to_idx": {1: 0, 2: 1},
            "product_to_idx": {10: 0, 20: 1},
        }
        mock_train.return_value = {"mode": "full"}

        result = partial_fit_from_buffer()
        mock_train.assert_called_once()

    @patch("app.services.trainer.data_fetcher")
    @patch("app.services.trainer.model_store")
    @patch("app.services.trainer.interaction_buffer")
    def test_does_partial_fit_when_ids_known(
        self, mock_buffer, mock_store, mock_data_fetcher
    ):
        mock_buffer.drain.return_value = [
            {"customer_id": 1, "product_id": 10, "weight": 1.0},
            {"customer_id": 2, "product_id": 20, "weight": 3.0},
        ]
        mock_store.is_loaded = True
        mock_store.mappings = {
            "user_ids": [1, 2],
            "product_ids": [10, 20],
            "category_ids": [],
            "user_to_idx": {1: 0, 2: 1},
            "product_to_idx": {10: 0, 20: 1},
            "category_to_idx": {},
        }
        mock_store.item_features = None
        mock_store.model = MagicMock()
        mock_store.metadata = {"popular_items": [10], "n_interactions": 100}

        mock_data_fetcher.fetch_interactions.return_value = [
            {"customer_id": 1, "product_id": 10, "weight": 5.0},
        ]

        result = partial_fit_from_buffer()

        assert result is not None
        assert result["mode"] == "partial"
        assert result["n_new_interactions"] == 2
        mock_store.model.fit_partial.assert_called_once()
        mock_store.save.assert_called_once()
