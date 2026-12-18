import asyncio
import json
import logging
import threading

from aiokafka import AIOKafkaConsumer

from app.config import settings
from app.services.interaction_buffer import EVENT_WEIGHTS, interaction_buffer

logger = logging.getLogger(__name__)

# Topics that carry behavior events relevant to recommendations
BEHAVIOR_TOPICS = ["products", "cart", "orders"]

# Lock to prevent concurrent training triggers
_training_lock = threading.Lock()


async def start_kafka_consumer() -> None:
    """Start consuming Kafka behavior events and buffering them in Redis.

    Runs indefinitely as a background asyncio task. Retries on connection
    failures with exponential backoff.
    """
    backoff = 1

    while True:
        try:
            consumer = AIOKafkaConsumer(
                *BEHAVIOR_TOPICS,
                bootstrap_servers=settings.kafka_brokers,
                group_id=settings.kafka_consumer_group,
                auto_offset_reset="latest",
                enable_auto_commit=True,
                value_deserializer=lambda v: json.loads(v.decode("utf-8")),
            )
            await consumer.start()
            logger.info(
                f"Kafka consumer started — topics: {BEHAVIOR_TOPICS}, "
                f"group: {settings.kafka_consumer_group}, "
                f"retrain threshold: {settings.kafka_retrain_threshold}"
            )
            backoff = 1  # reset on successful connect

            try:
                async for msg in consumer:
                    try:
                        _process_message(msg.value)
                    except Exception as e:
                        logger.error(f"Error processing message: {e}")
            finally:
                await consumer.stop()

        except Exception as e:
            logger.warning(f"Kafka consumer error: {e} — retrying in {backoff}s")
            await asyncio.sleep(backoff)
            backoff = min(backoff * 2, 60)


def _process_message(message: dict) -> None:
    """Process a single Kafka message envelope and check retrain threshold."""
    event = message.get("event")
    payload = message.get("payload", {})

    if not event or event not in EVENT_WEIGHTS:
        return

    interaction_buffer.add(event, payload)
    _check_threshold()


def _check_threshold() -> None:
    """If buffer size >= threshold, trigger partial fit in a background thread."""
    threshold = settings.kafka_retrain_threshold
    if threshold <= 0:
        return

    buffer_size = interaction_buffer.size()
    if buffer_size < threshold:
        return

    if not _training_lock.acquire(blocking=False):
        # Training already in progress — skip
        return

    try:
        logger.info(
            f"Buffer reached {buffer_size} events (threshold={threshold}) "
            "— triggering retrain"
        )
        # Run in a thread to not block the async consumer loop
        thread = threading.Thread(target=_run_partial_fit, daemon=True)
        thread.start()
    except Exception:
        _training_lock.release()
        raise


def _run_partial_fit() -> None:
    """Execute partial fit and release the training lock."""
    try:
        from app.services.trainer import partial_fit_from_buffer

        result = partial_fit_from_buffer()
        if result:
            logger.info(f"Retrain completed: {result}")
    except Exception as e:
        logger.error(f"Retrain failed: {e}")
    finally:
        _training_lock.release()
