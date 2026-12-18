import os

from pydantic_settings import BaseSettings


# Measured, not guessed: on the S6 benchmark (927k interactions) fit is fastest
# at 4 threads and gets *worse* beyond it — 21.3s at 2, 15.8s at 4, 25.6s at 6,
# 29.7s at 10. LightFM's WARP updates shared embedding vectors without locks, so
# past a handful of threads the extra workers buy cache contention, not throughput.
# See docs/benchmarks/num_threads_sweep_s6.csv; re-sweep before raising this on
# different hardware.
TRAINING_THREAD_SWEET_SPOT = 4


def _available_cpus() -> int:
    """CPUs this process may actually run on.

    os.cpu_count() reports the host's CPUs, which overstates what a container
    pinned to a cpuset is allowed to use; sched_getaffinity respects that pinning.
    Not available on macOS, hence the fallback.
    """
    try:
        return len(os.sched_getaffinity(0))
    except AttributeError:
        return os.cpu_count() or 2


class Settings(BaseSettings):
    laravel_api_url: str = "http://nginx"
    internal_api_key: str = ""
    redis_host: str = "redis"
    redis_port: int = 6379
    model_dir: str = "/app/models"
    retrain_interval_hours: int = 6
    kafka_brokers: str = "kafka:29092"
    kafka_consumer_group: str = "recommendations"
    kafka_retrain_threshold: int = 5
    training_data_window_days: int = 90
    training_max_interactions: int = 500_000
    # 0 = auto: the measured sweet spot, capped by what the container actually has.
    training_num_threads: int = 0

    model_config = {"env_file": ".env"}

    @property
    def num_threads(self) -> int:
        return self.training_num_threads or min(TRAINING_THREAD_SWEET_SPOT, _available_cpus())


settings = Settings()
