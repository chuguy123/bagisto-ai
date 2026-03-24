from unittest.mock import MagicMock, patch

from app.services.data_fetcher import DataFetcher


def _mock_response(data, last_page=1):
    """Create a mock httpx response."""
    resp = MagicMock()
    resp.status_code = 200
    resp.raise_for_status = MagicMock()
    resp.json.return_value = {"data": data, "last_page": last_page, "current_page": 1}
    return resp


def test_fetch_interactions_single_page():
    fetcher = DataFetcher()
    interactions = [
        {"customer_id": 1, "product_id": 10, "weight": 5.0},
        {"customer_id": 2, "product_id": 20, "weight": 3.0},
    ]

    with patch("app.services.data_fetcher.httpx.get", return_value=_mock_response(interactions)):
        result = fetcher.fetch_interactions()

    assert len(result) == 2
    assert result[0]["customer_id"] == 1


def test_fetch_interactions_multiple_pages():
    fetcher = DataFetcher()
    page1_data = [{"customer_id": 1, "product_id": 10, "weight": 5.0}]
    page2_data = [{"customer_id": 2, "product_id": 20, "weight": 3.0}]

    page1_resp = MagicMock()
    page1_resp.raise_for_status = MagicMock()
    page1_resp.json.return_value = {"data": page1_data, "last_page": 2, "current_page": 1}

    page2_resp = MagicMock()
    page2_resp.raise_for_status = MagicMock()
    page2_resp.json.return_value = {"data": page2_data, "last_page": 2, "current_page": 2}

    with patch("app.services.data_fetcher.httpx.get", side_effect=[page1_resp, page2_resp]):
        result = fetcher.fetch_interactions()

    assert len(result) == 2


def test_fetch_products():
    fetcher = DataFetcher()
    products = [
        {"id": 10, "category_ids": [1, 2]},
        {"id": 20, "category_ids": [1]},
    ]

    with patch("app.services.data_fetcher.httpx.get", return_value=_mock_response(products)):
        result = fetcher.fetch_products()

    assert len(result) == 2
    assert result[0]["category_ids"] == [1, 2]
