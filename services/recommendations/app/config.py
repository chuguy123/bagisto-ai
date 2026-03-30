from pydantic_settings import BaseSettings


class Settings(BaseSettings):
    laravel_api_url: str = "http://nginx"
    internal_api_key: str = ""
    redis_host: str = "redis"
    redis_port: int = 6379
    model_dir: str = "/app/models"
    retrain_interval_hours: int = 6
    kafka_brokers: str = "kafka:29092"
    kafka_consumer_group: str = "recommendations"
    kafka_retrain_threshold: int = 50
    training_data_window_days: int = 90
    training_max_interactions: int = 500_000

    model_config = {"env_file": ".env"}


settings = Settings()
