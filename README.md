# Bagisto AI — real-time personalized recommendations for e-commerce

An event-driven recommendation system built on top of [Bagisto](https://bagisto.com) (Laravel 11 + Vue). Customer behavior is streamed through **Kafka** to a **Python / FastAPI** ML microservice that learns from it and serves "Recommended for you" and "Similar products" blocks to the storefront in near real time.

> Built end-to-end by me — from the event pipeline and ML service to the Laravel API, caching, Docker environment and tests. Developed in an AI-assisted workflow (Claude Code + Laravel Boost MCP, see [`AGENTS.md`](AGENTS.md)) with every change reviewed and covered by tests.

## What it does

- Tracks customer behavior — product views, add-to-cart, purchases, wishlist.
- Streams events through Kafka (`products`, `cart`, `orders` topics) to the recommendation service.
- Learns continuously with the **LightFM** hybrid model:
  - **Partial fit** (fast path, seconds) when buffered events only involve known users and products;
  - **Full retrain** when new users or products appear, plus a scheduled full retrain every 6 hours.
- Invalidates Laravel's recommendation cache after training, so the storefront shows updated results right away.
- Falls back to popular products for new users without history (cold start).
- Shows recommendations on the homepage ("Recommended for you") and product page ("Similar products").

## Architecture

```mermaid
flowchart LR
    U[Customer actions] --> L[Laravel / Bagisto<br/>event listeners]
    L --> DB[(MySQL<br/>user_behaviors)]
    L -->|async via queue| K[Kafka]
    K --> C[Python service<br/>aiokafka consumer]
    C --> B[(Redis buffer)]
    B -->|threshold reached| T{All IDs known?}
    T -->|yes| P[Partial fit]
    T -->|no| F[Full retrain]
    S[Scheduler, every 6h] --> F
    F -->|fetch via internal API| L
    P & F --> M[(Model store)]
    P & F -->|flush cache| L
    M --> R[FastAPI endpoints]
    L -->|/api/v1/recommendations| R
    L --> UI[Storefront carousels]
```

Detailed diagrams (training decision flow, data flow): [`docs/recommendations-architecture.md`](docs/recommendations-architecture.md).

## Key engineering decisions

| Problem | Solution |
|---|---|
| Retraining on every event is too expensive | Events are buffered in Redis; training starts only after a threshold, with a lock so only one training runs at a time |
| Full retrain is slow, but new users/products need it | Partial fit (`fit_partial`, 10 epochs) for known IDs; full retrain (30 epochs) only when new IDs appear |
| Training data grows forever | Training window of 90 days, max 500K interactions; `behaviors:prune` artisan command removes rows older than 180 days |
| Stale recommendations in cache | The Python service calls an internal Laravel endpoint to flush the recommendation cache after each training |
| Cold start | Popular-products fallback for users without history |
| Security between services | Internal API protected by a service key; customer API via Laravel Sanctum tokens |

## Tech stack

**Backend:** PHP 8.3, Laravel 11, Bagisto, Sanctum, Horizon (queues), Octane, MySQL, Redis, Elasticsearch
**ML service:** Python, FastAPI, LightFM, aiokafka, APScheduler, Pydantic
**Infrastructure:** Docker Compose (app, nginx, MySQL, Redis, Horizon, scheduler, Kafka, Zookeeper, Kafka UI, Elasticsearch, recommendation service), Makefile
**Frontend:** Vue.js (Bagisto storefront)
**Testing:** Pest / PHPUnit (API feature tests), pytest (Kafka consumer, buffer, training, partial fit, recommendations)
**Extras:** Telegram notifications, abandoned-cart reminders with caching

## API

| Method | Endpoint | Description |
|---|---|---|
| POST | `/api/v1/auth/token` | Get a Sanctum token |
| GET/POST | `/api/v1/behaviors` | Read / record customer behavior |
| GET | `/api/v1/recommendations` | Personal recommendations |
| GET | `/api/v1/recommendations/similar/{productId}` | Similar products |
| GET | `/api/v1/internal/interactions`, `/internal/products` | Training data export for the ML service |
| POST | `/api/v1/internal/cache/flush-recommendations` | Cache invalidation after training |

ML service: `GET /recommendations/{customer_id}`, `GET /similar/{product_id}`, `GET /popular`, `POST /train`, `GET /health`.

## Run locally

```bash
make setup     # build images, start all containers, build frontend
make help      # list all available commands
```

Demo data and interactions:

```bash
make artisan cmd="app:seed-realistic-store"   # products, customers, behavior history
make artisan cmd="app:demo-user"              # demo customer profile
make artisan cmd="app:demo-interact"          # simulate interactions and watch recommendations update
```

Kafka UI is available for inspecting topics.

## Tests

```bash
make test                                   # Laravel feature tests (Pest)
docker compose exec recommendations pytest  # ML service tests
```

## AI-assisted development

The project was developed with Claude Code. [`AGENTS.md`](AGENTS.md) contains the rules and context for AI agents (Laravel Boost guidelines, MCP tools, testing conventions). The workflow: break a task into steps, give the agent project context and rules, review every generated change, and verify it with tests before merging.

---

Based on [Bagisto](https://github.com/bagisto/bagisto) (MIT License).
