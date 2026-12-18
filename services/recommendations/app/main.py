import asyncio
import logging
from contextlib import asynccontextmanager

from apscheduler.schedulers.background import BackgroundScheduler
from fastapi import FastAPI

from app.config import settings
from app.routers import health
from app.services.model_store import model_store

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

scheduler = BackgroundScheduler()
_kafka_task: asyncio.Task | None = None


def scheduled_train():
    """Run training on schedule."""
    from app.services.trainer import train_model

    logger.info("Scheduled retraining started")
    try:
        train_model()
        logger.info("Scheduled retraining completed")
    except Exception as e:
        logger.error(f"Scheduled retraining failed: {e}")


@asynccontextmanager
async def lifespan(app: FastAPI):
    global _kafka_task

    # Startup: try to load existing model
    model_store.reload()
    if model_store.is_loaded:
        logger.info("Model loaded from disk on startup")
    else:
        logger.info("No trained model found — call POST /train to train")

    # Start Kafka consumer as background task
    if settings.kafka_brokers:
        from app.services.kafka_consumer import start_kafka_consumer

        _kafka_task = asyncio.create_task(start_kafka_consumer())
        logger.info("Kafka consumer background task started")

    # Start periodic retraining
    if settings.retrain_interval_hours > 0:
        scheduler.add_job(
            scheduled_train,
            "interval",
            hours=settings.retrain_interval_hours,
            id="retrain",
            replace_existing=True,
        )
        scheduler.start()
        logger.info(f"Retraining scheduled every {settings.retrain_interval_hours}h")

    yield

    # Shutdown
    if _kafka_task:
        _kafka_task.cancel()
        try:
            await _kafka_task
        except asyncio.CancelledError:
            pass
    scheduler.shutdown(wait=False)


app = FastAPI(title="Bagisto Recommendations", version="1.0.0", lifespan=lifespan)

# Routers
app.include_router(health.router)

# Import here to avoid circular imports — routers registered after app creation
from app.routers import recommendations, train  # noqa: E402

app.include_router(train.router)
app.include_router(recommendations.router)
