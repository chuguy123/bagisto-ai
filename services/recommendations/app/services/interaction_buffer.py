import json
import logging
from typing import Any

import redis

from app.config import settings

logger = logging.getLogger(__name__)

BUFFER_KEY = "recommendations:interaction_buffer"

# Kafka event → weight mapping (mirrors BehaviorEventType in Laravel)
EVENT_WEIGHTS: dict[str, float] = {
    "product.viewed": 1.0,
    "cart.item_added": 3.0,
    "cart.item_removed": -1.0,
    "product.wishlisted": 2.0,
    "product.purchased": 5.0,
}


class InteractionBuffer:
    """Redis-backed buffer for real-time behavior events from Kafka.

    Events are stored as a Redis list of JSON strings. During training,
    the buffer is drained (atomically) and merged with the API data.
    """

    def __init__(self):
        self._redis: redis.Redis | None = None

    @property
    def redis(self) -> redis.Redis:
        if self._redis is None:
            self._redis = redis.Redis(
                host=settings.redis_host,
                port=settings.redis_port,
                decode_responses=True,
            )
        return self._redis

    def add(self, event: str, payload: dict[str, Any]) -> None:
        """Add a behavior event to the buffer."""
        weight = EVENT_WEIGHTS.get(event)
        if weight is None:
            return

        customer_id = payload.get("customer_id")
        product_id = payload.get("product_id")
        if not customer_id or not product_id:
            return

        interaction = json.dumps({
            "customer_id": int(customer_id),
            "product_id": int(product_id),
            "weight": weight,
        })
        self.redis.rpush(BUFFER_KEY, interaction)
        logger.debug(f"Buffered {event}: customer={customer_id} product={product_id}")

    def drain(self) -> list[dict[str, Any]]:
        """Atomically drain all buffered interactions.

        Uses a Redis rename + read pattern to avoid losing events
        that arrive during drain.
        """
        temp_key = f"{BUFFER_KEY}:draining"

        pipe = self.redis.pipeline()
        pipe.rename(BUFFER_KEY, temp_key)
        try:
            pipe.execute()
        except redis.exceptions.ResponseError:
            # Key doesn't exist — nothing to drain
            return []

        raw_items = self.redis.lrange(temp_key, 0, -1)
        self.redis.delete(temp_key)

        interactions = []
        for raw in raw_items:
            try:
                interactions.append(json.loads(raw))
            except json.JSONDecodeError:
                logger.warning(f"Skipping malformed buffer entry: {raw}")

        logger.info(f"Drained {len(interactions)} interactions from buffer")
        return interactions

    def size(self) -> int:
        """Get current buffer size."""
        return self.redis.llen(BUFFER_KEY)


interaction_buffer = InteractionBuffer()
