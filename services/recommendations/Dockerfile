FROM python:3.11-slim

WORKDIR /app

# Install build dependencies for LightFM (Cython/C extensions)
# libgomp1 is needed at runtime for OpenMP support
RUN apt-get update && \
    apt-get install -y --no-install-recommends gcc g++ python3-dev libgomp1 libsnappy-dev && \
    rm -rf /var/lib/apt/lists/*

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

# Remove build-only dependencies, keep libgomp1 for runtime
RUN apt-get purge -y --auto-remove gcc g++ python3-dev && \
    apt-get update && apt-get install -y --no-install-recommends libgomp1 libsnappy1v5 && \
    rm -rf /var/lib/apt/lists/*

COPY . .

RUN mkdir -p /app/models

EXPOSE 8001

CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001"]
