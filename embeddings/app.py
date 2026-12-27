"""Internal Model2Vec embedding service for the Bayt Al Hikmah author index.

The model is a static, multilingual table distilled from BAAI/bge-m3. It runs
on CPU, needs no GPU or external API, and produces 256-dimensional vectors.
"""

import hmac
import os

from fastapi import FastAPI, Header, HTTPException
from model2vec import StaticModel
from pydantic import BaseModel, Field

MODEL_NAME = os.getenv("MODEL2VEC_MODEL", "minishlab/potion-multilingual-128M")
TOKEN = os.getenv("MODEL2VEC_TOKEN", "")
MAX_TEXTS = int(os.getenv("MODEL2VEC_MAX_TEXTS", "512"))

if not TOKEN:
    raise RuntimeError("MODEL2VEC_TOKEN is required")

MODEL = StaticModel.from_pretrained(MODEL_NAME)
DIMENSIONS = int(MODEL.encode(["اختبار"], normalize=True).shape[1])

app = FastAPI(title="Bayt Al Hikmah embeddings", docs_url=None, redoc_url=None)


class EmbedRequest(BaseModel):
    texts: list[str] = Field(min_length=1, max_length=MAX_TEXTS)


@app.get("/healthz")
def health() -> dict:
    return {"ok": True, "model": MODEL_NAME, "dimensions": DIMENSIONS}


@app.post("/embed")
def embed(request: EmbedRequest, authorization: str = Header(default="")) -> dict:
    if not hmac.compare_digest(authorization, f"Bearer {TOKEN}"):
        raise HTTPException(status_code=401, detail="Invalid or missing embedding token.")

    texts = [text.strip() for text in request.texts if text.strip()]

    if not texts:
        return {"model": MODEL_NAME, "dimensions": DIMENSIONS, "vectors": []}

    vectors = MODEL.encode(texts, normalize=True)

    if vectors.ndim != 2 or vectors.shape[0] != len(texts) or vectors.shape[1] != DIMENSIONS:
        raise HTTPException(status_code=500, detail="The model returned an unexpected shape.")

    return {
        "model": MODEL_NAME,
        "dimensions": DIMENSIONS,
        "vectors": vectors.astype(float).tolist(),
    }
