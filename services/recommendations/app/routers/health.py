from fastapi import APIRouter

from app.services.model_store import model_store

router = APIRouter()


@router.get("/health")
def health():
    return {
        "status": "ok",
        "model_loaded": model_store.is_loaded,
        "last_trained_at": model_store.last_trained_at,
    }
