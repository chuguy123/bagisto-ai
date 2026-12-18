from unittest.mock import MagicMock, patch, call

from app.services.kafka_consumer import _process_message, _check_threshold


class TestProcessMessage:
    """Test the Kafka message processing logic."""

    @patch("app.services.kafka_consumer._check_threshold")
    @patch("app.services.kafka_consumer.interaction_buffer")
    def test_processes_product_viewed(self, mock_buffer, mock_check):
        msg = {
            "event": "product.viewed",
            "payload": {"customer_id": 1, "product_id": 42},
            "meta": {"source": "bagisto", "version": "1.0", "timestamp": "2026-03-30T10:00:00+00:00"},
        }
        _process_message(msg)
        mock_buffer.add.assert_called_once_with("product.viewed", {"customer_id": 1, "product_id": 42})
        mock_check.assert_called_once()

    @patch("app.services.kafka_consumer._check_threshold")
    @patch("app.services.kafka_consumer.interaction_buffer")
    def test_processes_cart_item_added(self, mock_buffer, mock_check):
        msg = {
            "event": "cart.item_added",
            "payload": {"customer_id": 5, "product_id": 100, "qty": 2},
            "meta": {"source": "bagisto", "version": "1.0"},
        }
        _process_message(msg)
        mock_buffer.add.assert_called_once_with(
            "cart.item_added",
            {"customer_id": 5, "product_id": 100, "qty": 2},
        )

    @patch("app.services.kafka_consumer._check_threshold")
    @patch("app.services.kafka_consumer.interaction_buffer")
    def test_processes_purchase(self, mock_buffer, mock_check):
        msg = {
            "event": "product.purchased",
            "payload": {"customer_id": 3, "product_id": 77, "qty": 1, "price": 49.99, "order_id": 12},
            "meta": {"source": "bagisto"},
        }
        _process_message(msg)
        mock_buffer.add.assert_called_once()

    @patch("app.services.kafka_consumer._check_threshold")
    @patch("app.services.kafka_consumer.interaction_buffer")
    def test_processes_wishlist(self, mock_buffer, mock_check):
        msg = {
            "event": "product.wishlisted",
            "payload": {"customer_id": 2, "product_id": 55},
            "meta": {"source": "bagisto"},
        }
        _process_message(msg)
        mock_buffer.add.assert_called_once_with("product.wishlisted", {"customer_id": 2, "product_id": 55})

    @patch("app.services.kafka_consumer._check_threshold")
    @patch("app.services.kafka_consumer.interaction_buffer")
    def test_ignores_irrelevant_event(self, mock_buffer, mock_check):
        msg = {
            "event": "user.registered",
            "payload": {"customer_id": 1},
            "meta": {"source": "bagisto"},
        }
        _process_message(msg)
        mock_buffer.add.assert_not_called()
        mock_check.assert_not_called()

    @patch("app.services.kafka_consumer._check_threshold")
    @patch("app.services.kafka_consumer.interaction_buffer")
    def test_ignores_missing_event(self, mock_buffer, mock_check):
        msg = {"payload": {"customer_id": 1, "product_id": 42}}
        _process_message(msg)
        mock_buffer.add.assert_not_called()

    @patch("app.services.kafka_consumer._check_threshold")
    @patch("app.services.kafka_consumer.interaction_buffer")
    def test_ignores_empty_message(self, mock_buffer, mock_check):
        _process_message({})
        mock_buffer.add.assert_not_called()


class TestCheckThreshold:
    """Test the threshold-based retrain triggering."""

    @patch("app.services.kafka_consumer.interaction_buffer")
    @patch("app.services.kafka_consumer.settings")
    def test_no_trigger_below_threshold(self, mock_settings, mock_buffer):
        mock_settings.kafka_retrain_threshold = 50
        mock_buffer.size.return_value = 49

        _check_threshold()
        # Should not attempt to start training

    @patch("app.services.kafka_consumer.threading")
    @patch("app.services.kafka_consumer.interaction_buffer")
    @patch("app.services.kafka_consumer.settings")
    def test_triggers_at_threshold(self, mock_settings, mock_buffer, mock_threading):
        mock_settings.kafka_retrain_threshold = 50
        mock_buffer.size.return_value = 50

        # Ensure lock is acquirable
        from app.services.kafka_consumer import _training_lock
        if _training_lock.locked():
            _training_lock.release()

        _check_threshold()
        mock_threading.Thread.assert_called_once()
        mock_threading.Thread.return_value.start.assert_called_once()

        # Clean up lock
        if _training_lock.locked():
            _training_lock.release()

    @patch("app.services.kafka_consumer.interaction_buffer")
    @patch("app.services.kafka_consumer.settings")
    def test_disabled_when_threshold_zero(self, mock_settings, mock_buffer):
        mock_settings.kafka_retrain_threshold = 0
        mock_buffer.size.return_value = 100

        _check_threshold()
        # size() should not even be called when threshold is disabled
        mock_buffer.size.assert_not_called()

    @patch("app.services.kafka_consumer.threading")
    @patch("app.services.kafka_consumer.interaction_buffer")
    @patch("app.services.kafka_consumer.settings")
    def test_skips_if_training_in_progress(self, mock_settings, mock_buffer, mock_threading):
        mock_settings.kafka_retrain_threshold = 5
        mock_buffer.size.return_value = 10

        from app.services.kafka_consumer import _training_lock
        # Simulate training in progress
        _training_lock.acquire()

        try:
            _check_threshold()
            mock_threading.Thread.assert_not_called()
        finally:
            _training_lock.release()
