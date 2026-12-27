# Model2Vec embeddings for author matching

A small internal HTTP service around
[Model2Vec](https://github.com/MinishLab/model2vec) using
`minishlab/potion-multilingual-128M`: a 256-dimensional static multilingual
model distilled from BAAI/bge-m3. It runs on CPU, has no API quota, and is
reached only by the Laravel API and worker.

```bash
docker build -t bayt-al-hikmah-embeddings .
docker run --rm --network host \
  -e MODEL2VEC_TOKEN=dev-token \
  bayt-al-hikmah-embeddings
```

```bash
curl http://127.0.0.1:8091/healthz

curl -X POST http://127.0.0.1:8091/embed \
  -H 'Authorization: Bearer dev-token' \
  -H 'Content-Type: application/json' \
  -d '{"texts":["ابن الجوزي","أبو الفرج ابن الجوزي"]}'
```

`GET /healthz` is unauthenticated; `/embed` requires the bearer token. For
local development, `docker compose -f compose.dev.yml up` binds
`127.0.0.1:8091`, which the API dev container can reach over host networking.
