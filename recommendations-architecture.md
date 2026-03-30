# Recommendation System Architecture

Paste the code blocks below into https://mermaid.live to render diagrams.

---

## 1. Full System Overview

```mermaid
flowchart TB
    subgraph USER["Customer Actions"]
        A1[View product]
        A2[Add to cart]
        A3[Purchase]
        A4[Add to wishlist]
    end

    subgraph LARAVEL["Laravel / Bagisto"]
        direction TB
        L1[Event Listeners]
        DB[(user_behaviors<br/>MySQL)]
        KP[KafkaProducer<br/>async via queue]
        API_OUT["/api/v1/internal/interactions<br/><i>since, per_page, page</i>"]
        API_PROD["/api/v1/internal/products<br/><i>category_ids</i>"]
        API_REC["/api/v1/recommendations<br/><i>customer-facing</i>"]
        PRUNE["behaviors:prune<br/><i>daily, --days=180</i>"]
    end

    subgraph KAFKA["Apache Kafka"]
        T1[products topic]
        T2[cart topic]
        T3[orders topic]
    end

    subgraph PYTHON["Python Recommendation Service :8001"]
        direction TB
        KC[Kafka Consumer<br/><i>aiokafka, async</i>]
        BUF[(Redis Buffer<br/><i>interaction_buffer</i>)]
        THR{buffer >= threshold?}

        subgraph TRAINING["Training Pipeline"]
            direction TB
            DF[DataFetcher<br/><i>window: 90d, max: 500K</i>]
            TR_FULL[Full Retrain<br/><i>fit, 30 epochs</i>]
            TR_PART[Partial Fit<br/><i>fit_partial, 10 epochs</i>]
            NEW{New user/product IDs?}
        end

        subgraph MODEL["Model Store"]
            direction TB
            MS[(model.pkl<br/>mappings.pkl<br/>metadata.pkl)]
        end

        subgraph SERVING["Serving"]
            direction TB
            REC_USER["GET /recommendations/{customer_id}"]
            REC_SIM["GET /similar/{product_id}"]
            REC_POP["GET /popular"]
        end

        SCHED["APScheduler<br/><i>every 6h — full retrain</i>"]
    end

    subgraph FRONTEND["Shop Frontend"]
        CAR1["Homepage carousel<br/><i>Recommended For You</i>"]
        CAR2["PDP carousel<br/><i>Similar Products</i>"]
    end

    %% User → Laravel
    A1 & A2 & A3 & A4 --> L1
    L1 --> DB
    L1 --> KP
    PRUNE -.->|deletes old rows| DB

    %% Laravel → Kafka
    KP --> T1 & T2 & T3

    %% Kafka → Python
    T1 & T2 & T3 --> KC
    KC --> BUF
    BUF --> THR

    %% Threshold decision
    THR -->|No| KC
    THR -->|Yes| NEW

    %% Training decision
    NEW -->|"All IDs known"| TR_PART
    NEW -->|"New IDs found"| TR_FULL
    SCHED -->|"every 6h"| TR_FULL

    %% DataFetcher
    TR_FULL --> DF
    DF -->|"HTTP GET + since"| API_OUT
    DF -->|"HTTP GET"| API_PROD

    %% Model save
    TR_FULL --> MS
    TR_PART --> MS

    %% Serving
    MS --> REC_USER & REC_SIM & REC_POP

    %% Laravel ↔ Python (recommendations)
    API_REC -->|"HTTP GET"| REC_USER
    API_REC -->|"HTTP GET"| REC_SIM

    %% Frontend
    API_REC --> CAR1 & CAR2

    style USER fill:#e1f5fe
    style LARAVEL fill:#fff3e0
    style KAFKA fill:#f3e5f5
    style PYTHON fill:#e8f5e9
    style FRONTEND fill:#fce4ec
    style TRAINING fill:#f1f8e9
    style MODEL fill:#fff9c4
    style SERVING fill:#e0f2f1
```

---

## 2. Training Decision Flow

```mermaid
flowchart TD
    START((Kafka event<br/>received)) --> ADD[Add to Redis buffer]
    ADD --> CHECK{buffer.size >= threshold?}
    CHECK -->|"No (e.g. 4/50)"| WAIT((Wait for<br/>next event))
    CHECK -->|"Yes (e.g. 50/50)"| LOCK{Training lock<br/>available?}
    LOCK -->|No — training<br/>already running| WAIT
    LOCK -->|Yes| DRAIN[Drain buffer<br/>atomically]
    DRAIN --> MODEL_CHECK{Model loaded?}
    MODEL_CHECK -->|No| FULL_RETRAIN

    MODEL_CHECK -->|Yes| ID_CHECK{All user & product<br/>IDs known to model?}
    ID_CHECK -->|"Yes — fast path"| PARTIAL["fit_partial()<br/>10 epochs, ~seconds"]
    ID_CHECK -->|"No — new users<br/>or products"| FULL_RETRAIN["Full retrain<br/>fetch API + fit 30 epochs"]

    PARTIAL --> SAVE[Save model to disk]
    FULL_RETRAIN --> FETCH["Fetch from API<br/>window: 90 days<br/>max: 500K rows"]
    FETCH --> SAVE
    SAVE --> RELEASE[Release lock]
    RELEASE --> WAIT

    subgraph SCHEDULED["Periodic (every 6h)"]
        CRON((APScheduler)) --> FULL_RETRAIN
    end

    style START fill:#4caf50,color:#fff
    style WAIT fill:#9e9e9e,color:#fff
    style PARTIAL fill:#8bc34a
    style FULL_RETRAIN fill:#ff9800
    style SAVE fill:#2196f3,color:#fff
```

---

## 3. Data Lifecycle

```mermaid
flowchart LR
    subgraph REALTIME["Real-time (seconds)"]
        E[User event] --> L[Laravel listener]
        L --> DB[(MySQL<br/>user_behaviors)]
        L --> K[Kafka topic]
        K --> C[Python consumer]
        C --> R[(Redis buffer)]
    end

    subgraph TRAINING_CYCLE["Training (minutes)"]
        R -->|"threshold reached"| T[Trainer]
        DB -->|"API fetch<br/>last 90 days"| T
        T --> M[(Model files<br/>on disk)]
    end

    subgraph SERVING_CYCLE["Serving (milliseconds)"]
        M --> S[Recommender]
        S --> CACHE[(Redis cache<br/>TTL 1h)]
        CACHE --> RESP[API response]
    end

    subgraph CLEANUP["Cleanup (daily)"]
        DB -.->|"behaviors:prune<br/>older than 180d"| TRASH[Deleted]
    end

    style REALTIME fill:#e8f5e9
    style TRAINING_CYCLE fill:#fff3e0
    style SERVING_CYCLE fill:#e1f5fe
    style CLEANUP fill:#ffebee
```

---

## 4. Config Reference

| Variable | Default | Description |
|---|---|---|
| `RETRAIN_INTERVAL_HOURS` | 6 | Periodic full retrain interval |
| `KAFKA_RETRAIN_THRESHOLD` | 50 | Events in buffer to trigger retrain |
| `TRAINING_DATA_WINDOW_DAYS` | 90 | Only fetch events from last N days (0 = all) |
| `TRAINING_MAX_INTERACTIONS` | 500000 | Max interactions per training run (RAM safety) |
| `behaviors:prune --days=` | 180 | Delete DB events older than N days |

Window (90d) < Prune (180d) — safety margin to expand training without data loss.
