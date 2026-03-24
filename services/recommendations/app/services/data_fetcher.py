import logging
from typing import Any

import httpx

from app.config import settings

logger = logging.getLogger(__name__)


class DataFetcher:
    """Fetches interaction and product data from the Laravel API."""

    def __init__(self):
        self.base_url = settings.laravel_api_url.rstrip("/")
        self.headers = {"Authorization": f"Bearer {settings.internal_api_key}"}

    def fetch_interactions(self, since: str | None = None) -> list[dict[str, Any]]:
        """Fetch all user-item interactions, paginating through results."""
        interactions: list[dict[str, Any]] = []
        page = 1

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

            logger.info(f"Fetched page {page}: {len(rows)} interactions")

            if page >= data.get("last_page", 1):
                break
            page += 1

        logger.info(f"Total interactions fetched: {len(interactions)}")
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


data_fetcher = DataFetcher()
