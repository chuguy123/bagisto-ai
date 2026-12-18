import logging

from fastapi import APIRouter, HTTPException

from app.services.trainer import train_model

logger = logging.getLogger(__name__)

router = APIRouter()


@router.post("/train")
def train():
    """Trigger model training. Fetches fresh data from Laravel and retrains."""
    try:
        stats = train_model()
        return {"status": "ok", **stats}
    except ValueError as e:
        raise HTTPException(status_code=400, detail=str(e))
    except Exception as e:
        logger.exception("Training failed")
        raise HTTPException(status_code=500, detail=f"Training failed: {e}")
