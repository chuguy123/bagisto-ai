import os
import pickle
from datetime import datetime
from typing import Any

from app.config import settings


MODEL_FILE = "model.pkl"
MAPPINGS_FILE = "mappings.pkl"
METADATA_FILE = "metadata.pkl"


class ModelStore:
    """Handles saving and loading LightFM models, mappings, and metadata."""

    def __init__(self, model_dir: str = settings.model_dir):
        self.model_dir = model_dir
        self._model = None
        self._mappings: dict[str, Any] | None = None
        self._metadata: dict[str, Any] | None = None
        self._item_features = None

    @property
    def model(self):
        if self._model is None:
            self._load()
        return self._model

    @property
    def mappings(self) -> dict[str, Any] | None:
        if self._mappings is None:
            self._load()
        return self._mappings

    @property
    def metadata(self) -> dict[str, Any] | None:
        if self._metadata is None:
            self._load()
        return self._metadata

    @property
    def item_features(self):
        if self._item_features is None:
            self._load()
        return self._item_features

    @property
    def is_loaded(self) -> bool:
        return self._model is not None

    @property
    def last_trained_at(self) -> str | None:
        if self._metadata:
            return self._metadata.get("trained_at")
        return None

    def save(self, model, mappings: dict, item_features, metadata: dict) -> None:
        """Save model, mappings, item features, and metadata to disk."""
        os.makedirs(self.model_dir, exist_ok=True)

        metadata["trained_at"] = datetime.utcnow().isoformat()

        with open(os.path.join(self.model_dir, MODEL_FILE), "wb") as f:
            pickle.dump({"model": model, "item_features": item_features}, f)

        with open(os.path.join(self.model_dir, MAPPINGS_FILE), "wb") as f:
            pickle.dump(mappings, f)

        with open(os.path.join(self.model_dir, METADATA_FILE), "wb") as f:
            pickle.dump(metadata, f)

        self._model = model
        self._mappings = mappings
        self._item_features = item_features
        self._metadata = metadata

    def _load(self) -> None:
        """Load model from disk if available."""
        model_path = os.path.join(self.model_dir, MODEL_FILE)
        mappings_path = os.path.join(self.model_dir, MAPPINGS_FILE)
        metadata_path = os.path.join(self.model_dir, METADATA_FILE)

        if not all(os.path.exists(p) for p in [model_path, mappings_path, metadata_path]):
            return

        with open(model_path, "rb") as f:
            data = pickle.load(f)
            self._model = data["model"]
            self._item_features = data["item_features"]

        with open(mappings_path, "rb") as f:
            self._mappings = pickle.load(f)

        with open(metadata_path, "rb") as f:
            self._metadata = pickle.load(f)

    def reload(self) -> None:
        """Force reload from disk."""
        self._model = None
        self._mappings = None
        self._metadata = None
        self._item_features = None
        self._load()


# Singleton instance
model_store = ModelStore()
