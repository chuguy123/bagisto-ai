import logging
from datetime import datetime, timedelta, timezone
from typing import Any

import httpx

from app.config import settings

logger = logging.getLogger(__name__)


class DataFetcher:
    """Fetches interaction and product data from the Laravel API."""

    def __init__(self):
        self.base_url = settings.laravel_api_url.rstrip("/")
        self.headers = {"Authorization": f"Bearer {settings.internal_api_key}"}

    def fetch_interactions(self) -> list[dict[str, Any]]:
        """Fetch user-item interactions within the configured time window.

        Respects two limits:
        - training_data_window_days: only fetches events from the last N days
        - training_max_interactions: stops fetching after N interactions (RAM safety)

        Returns aggregated interactions: [{customer_id, product_id, weight}, ...]
        """
        interactions: list[dict[str, Any]] = []
        page = 1
        max_interactions = settings.training_max_interactions

        since = self._calculate_since()
        if since:
            logger.info(f"Fetching interactions since {since} ({settings.training_data_window_days} day window)")

        while True:
            params: dict[str, Any] = {"per_page": 5000, "page": page}
            if since:
                params["since"] = since

            response = httpx.get(
                f"{self.base_url}/api/v1/internal/interactions",
                headers=self.headers,
                params=params,
                timeout=30.0,
            )
            response.raise_for_status()
            data = response.json()

            rows = data.get("data", [])
            interactions.extend(rows)

            logger.info(f"Fetched page {page}: {len(rows)} interactions (total: {len(interactions)})")

            if len(interactions) >= max_interactions:
                logger.warning(
                    f"Reached max interactions limit ({max_interactions}), "
                    f"truncating from {len(interactions)}"
                )
                interactions = interactions[:max_interactions]
                break

            if page >= data.get("last_page", 1):
                break
            page += 1

        logger.info(
            f"Total interactions fetched: {len(interactions)} "
            f"(window: {settings.training_data_window_days}d, limit: {max_interactions})"
        )
        return interactions

    def fetch_products(self) -> list[dict[str, Any]]:
        """Fetch product metadata (id, category_ids) for item features."""
        products: list[dict[str, Any]] = []
        page = 1

        while True:
            response = httpx.get(
                f"{self.base_url}/api/v1/internal/products",
                headers=self.headers,
                params={"per_page": 5000, "page": page},
                timeout=30.0,
            )
            response.raise_for_status()
            data = response.json()

            rows = data.get("data", [])
            products.extend(rows)

            if page >= data.get("last_page", 1):
                break
            page += 1

        logger.info(f"Total products fetched: {len(products)}")
        return products

    @staticmethod
    def _calculate_since() -> str | None:
        """Calculate the 'since' date based on the training data window.

        Returns ISO 8601 date string, or None if window is 0 (unlimited).
        """
        days = settings.training_data_window_days
        if days <= 0:
            return None
        cutoff = datetime.now(timezone.utc) - timedelta(days=days)
        return cutoff.strftime("%Y-%m-%d")


data_fetcher = DataFetcher()
