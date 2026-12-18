from unittest.mock import MagicMock, patch, call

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


def test_fetch_interactions_makes_one_unpaginated_request():
    """Pagination was deliberately removed.

    The export endpoint aggregates with GROUP BY, so every extra page re-ran the
    full aggregation with a new OFFSET — quadratic in the number of pages. The
    endpoint streams the whole set in one response instead; this pins that down
    so pagination cannot creep back in.
    """
    fetcher = DataFetcher()
    rows = [
        {"customer_id": 1, "product_id": 10, "weight": 5.0},
        {"customer_id": 2, "product_id": 20, "weight": 3.0},
    ]

    with patch("app.services.data_fetcher.httpx.get", return_value=_mock_response(rows)) as mock_get:
        result = fetcher.fetch_interactions()

    assert len(result) == 2
    assert mock_get.call_count == 1
    params = mock_get.call_args.kwargs["params"]
    assert "page" not in params
    assert "per_page" not in params


def test_fetch_products_makes_one_unpaginated_request():
    fetcher = DataFetcher()
    products = [{"id": 10, "category_ids": [1]}, {"id": 20, "category_ids": [2]}]

    with patch("app.services.data_fetcher.httpx.get", return_value=_mock_response(products)) as mock_get:
        result = fetcher.fetch_products()

    assert len(result) == 2
    assert mock_get.call_count == 1
    assert "params" not in mock_get.call_args.kwargs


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


@patch("app.services.data_fetcher.settings")
def test_fetch_interactions_sends_since_param(mock_settings):
    mock_settings.laravel_api_url = "http://nginx"
    mock_settings.internal_api_key = "test-key"
    mock_settings.training_data_window_days = 90
    mock_settings.training_max_interactions = 500_000

    fetcher = DataFetcher()
    interactions = [{"customer_id": 1, "product_id": 10, "weight": 5.0}]

    with patch("app.services.data_fetcher.httpx.get", return_value=_mock_response(interactions)) as mock_get:
        fetcher.fetch_interactions()

    # Verify 'since' param was sent
    _, kwargs = mock_get.call_args
    assert "since" in kwargs["params"]


@patch("app.services.data_fetcher.settings")
def test_fetch_interactions_no_since_when_window_zero(mock_settings):
    mock_settings.laravel_api_url = "http://nginx"
    mock_settings.internal_api_key = "test-key"
    mock_settings.training_data_window_days = 0
    mock_settings.training_max_interactions = 500_000

    fetcher = DataFetcher()
    interactions = [{"customer_id": 1, "product_id": 10, "weight": 5.0}]

    with patch("app.services.data_fetcher.httpx.get", return_value=_mock_response(interactions)) as mock_get:
        fetcher.fetch_interactions()

    _, kwargs = mock_get.call_args
    assert "since" not in kwargs["params"]


@patch("app.services.data_fetcher.settings")
def test_fetch_interactions_respects_max_limit(mock_settings):
    mock_settings.laravel_api_url = "http://nginx"
    mock_settings.internal_api_key = "test-key"
    mock_settings.training_data_window_days = 0
    mock_settings.training_max_interactions = 3

    fetcher = DataFetcher()
    interactions = [
        {"customer_id": i, "product_id": i * 10, "weight": 1.0}
        for i in range(1, 6)  # 5 interactions, but limit is 3
    ]

    with patch("app.services.data_fetcher.httpx.get", return_value=_mock_response(interactions)):
        result = fetcher.fetch_interactions()

    assert len(result) == 3


def test_calculate_since_returns_date_string():
    with patch("app.services.data_fetcher.settings") as mock_settings:
        mock_settings.training_data_window_days = 90
        result = DataFetcher._calculate_since()
    assert result is not None
    # Should be a date string like "2026-01-01"
    assert len(result) == 10
    assert result[4] == "-"


def test_calculate_since_returns_none_when_disabled():
    with patch("app.services.data_fetcher.settings") as mock_settings:
        mock_settings.training_data_window_days = 0
        result = DataFetcher._calculate_since()
    assert result is None
