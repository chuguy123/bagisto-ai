import pytest
from fastapi.testclient import TestClient


@pytest.fixture
def client():
    """Create a test client for the FastAPI app."""
    from app.main import app
    return TestClient(app)


@pytest.fixture
def sample_interactions():
    """Sample interaction data mimicking Laravel export."""
    return [
        {"customer_id": 1, "product_id": 10, "weight": 5.0, "last_interaction": "2026-03-24T10:00:00"},
        {"customer_id": 1, "product_id": 20, "weight": 3.0, "last_interaction": "2026-03-24T10:00:00"},
        {"customer_id": 1, "product_id": 30, "weight": 1.0, "last_interaction": "2026-03-24T10:00:00"},
        {"customer_id": 2, "product_id": 10, "weight": 4.0, "last_interaction": "2026-03-24T10:00:00"},
        {"customer_id": 2, "product_id": 30, "weight": 5.0, "last_interaction": "2026-03-24T10:00:00"},
        {"customer_id": 2, "product_id": 40, "weight": 2.0, "last_interaction": "2026-03-24T10:00:00"},
        {"customer_id": 3, "product_id": 20, "weight": 3.0, "last_interaction": "2026-03-24T10:00:00"},
        {"customer_id": 3, "product_id": 40, "weight": 5.0, "last_interaction": "2026-03-24T10:00:00"},
        {"customer_id": 3, "product_id": 50, "weight": 1.0, "last_interaction": "2026-03-24T10:00:00"},
    ]


@pytest.fixture
def sample_products():
    """Sample product data mimicking Laravel export."""
    return [
        {"id": 10, "category_ids": [1, 2]},
        {"id": 20, "category_ids": [1]},
        {"id": 30, "category_ids": [2, 3]},
        {"id": 40, "category_ids": [3]},
        {"id": 50, "category_ids": [1, 3]},
    ]
