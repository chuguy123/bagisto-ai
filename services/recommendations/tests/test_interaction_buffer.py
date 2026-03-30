import json
from unittest.mock import MagicMock, patch

import pytest

from app.services.interaction_buffer import InteractionBuffer, EVENT_WEIGHTS


@pytest.fixture
def mock_redis():
    """Create a mock Redis client."""
    return MagicMock()


@pytest.fixture
def buffer(mock_redis):
    """Create an InteractionBuffer with a mocked Redis."""
    buf = InteractionBuffer()
    buf._redis = mock_redis
    return buf


class TestEventWeights:
    def test_all_behavior_events_have_weights(self):
        expected_events = {
            "product.viewed",
            "cart.item_added",
            "cart.item_removed",
            "product.wishlisted",
            "product.purchased",
        }
        assert set(EVENT_WEIGHTS.keys()) == expected_events

    def test_purchase_has_highest_weight(self):
        assert EVENT_WEIGHTS["product.purchased"] == 5.0

    def test_view_has_lowest_positive_weight(self):
        assert EVENT_WEIGHTS["product.viewed"] == 1.0

    def test_cart_remove_is_negative(self):
        assert EVENT_WEIGHTS["cart.item_removed"] < 0


class TestBufferAdd:
    def test_add_valid_event(self, buffer, mock_redis):
        buffer.add("product.viewed", {"customer_id": 1, "product_id": 42})

        mock_redis.rpush.assert_called_once()
        key, value = mock_redis.rpush.call_args[0]
        assert key == "recommendations:interaction_buffer"
        parsed = json.loads(value)
        assert parsed == {"customer_id": 1, "product_id": 42, "weight": 1.0}

    def test_add_purchase_event(self, buffer, mock_redis):
        buffer.add("product.purchased", {
            "customer_id": 5,
            "product_id": 100,
            "qty": 2,
            "price": 29.99,
            "order_id": 77,
        })

        _, value = mock_redis.rpush.call_args[0]
        parsed = json.loads(value)
        assert parsed["weight"] == 5.0
        assert parsed["customer_id"] == 5
        assert parsed["product_id"] == 100

    def test_ignores_unknown_event(self, buffer, mock_redis):
        buffer.add("user.registered", {"customer_id": 1})
        mock_redis.rpush.assert_not_called()

    def test_ignores_missing_customer_id(self, buffer, mock_redis):
        buffer.add("product.viewed", {"product_id": 42})
        mock_redis.rpush.assert_not_called()

    def test_ignores_missing_product_id(self, buffer, mock_redis):
        buffer.add("product.viewed", {"customer_id": 1})
        mock_redis.rpush.assert_not_called()


class TestBufferDrain:
    def test_drain_returns_interactions(self, buffer, mock_redis):
        items = [
            json.dumps({"customer_id": 1, "product_id": 10, "weight": 1.0}),
            json.dumps({"customer_id": 2, "product_id": 20, "weight": 5.0}),
        ]
        mock_redis.pipeline.return_value = mock_redis
        mock_redis.execute.return_value = [True]
        mock_redis.lrange.return_value = items
        mock_redis.delete.return_value = True

        result = buffer.drain()

        assert len(result) == 2
        assert result[0] == {"customer_id": 1, "product_id": 10, "weight": 1.0}
        assert result[1] == {"customer_id": 2, "product_id": 20, "weight": 5.0}

    def test_drain_empty_buffer(self, buffer, mock_redis):
        """When buffer key doesn't exist, rename fails — returns empty list."""
        import redis as redis_lib

        mock_redis.pipeline.return_value = mock_redis
        mock_redis.execute.side_effect = redis_lib.exceptions.ResponseError("no such key")

        result = buffer.drain()
        assert result == []

    def test_drain_skips_malformed_json(self, buffer, mock_redis):
        items = [
            json.dumps({"customer_id": 1, "product_id": 10, "weight": 1.0}),
            "not-valid-json{{{",
        ]
        mock_redis.pipeline.return_value = mock_redis
        mock_redis.execute.return_value = [True]
        mock_redis.lrange.return_value = items

        result = buffer.drain()
        assert len(result) == 1


class TestBufferSize:
    def test_size(self, buffer, mock_redis):
        mock_redis.llen.return_value = 42
        assert buffer.size() == 42
