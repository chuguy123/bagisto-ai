def test_health_returns_ok(client):
    response = client.get("/health")
    assert response.status_code == 200
    data = response.json()
    assert data["status"] == "ok"
    assert "model_loaded" in data
    assert "last_trained_at" in data


def test_health_no_model_initially(client):
    response = client.get("/health")
    data = response.json()
    assert data["model_loaded"] is False
    assert data["last_trained_at"] is None
