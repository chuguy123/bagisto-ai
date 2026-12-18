import logging

import httpx

from app.config import settings

logger = logging.getLogger(__name__)


def flush_laravel_recommendation_cache() -> None:
    """Call Laravel internal API to flush all recommendation caches.

    This ensures users see fresh recommendations immediately after retraining,
    without waiting for the 1-hour cache TTL to expire.
    """
    url = f"{settings.laravel_api_url.rstrip('/')}/api/v1/internal/cache/flush-recommendations"
    headers = {"Authorization": f"Bearer {settings.internal_api_key}"}

    try:
        response = httpx.post(url, headers=headers, timeout=10.0)
        response.raise_for_status()
        data = response.json()
        logger.info(f"Laravel recommendation cache flushed: {data}")
    except Exception as e:
        logger.warning(f"Failed to flush Laravel recommendation cache: {e}")
