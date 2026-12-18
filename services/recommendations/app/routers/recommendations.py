from fastapi import APIRouter, Query

from app.services.recommender import get_popular_items, get_similar_items, get_user_recommendations

router = APIRouter()


@router.get("/recommendations/{customer_id}")
def recommendations(customer_id: int, limit: int = Query(default=10, ge=1, le=50)):
    """Get personalized recommendations for a customer."""
    return get_user_recommendations(customer_id, n=limit)


@router.get("/similar/{product_id}")
def similar(product_id: int, limit: int = Query(default=8, ge=1, le=50)):
    """Get similar products based on item embeddings."""
    return get_similar_items(product_id, n=limit)


@router.get("/popular")
def popular(limit: int = Query(default=10, ge=1, le=50)):
    """Get globally popular products."""
    return get_popular_items(n=limit)
