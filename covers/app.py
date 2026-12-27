"""Internal book-cover matching service for Telegram imports.

Receives a Telegram photo and candidate cover images (all base64) and returns
the candidate that appears inside the photo, if any. Uses SIFT + RANSAC
homography so warped or multi-book photos still match.
"""

from __future__ import annotations

import base64
import binascii
import hmac
import os

import cv2
import numpy as np
from fastapi import FastAPI, Header, HTTPException
from pydantic import BaseModel, Field

from matcher import MatchConfig, match_images_many
from normalize import NormalizeConfig, encode_normalized, normalize_cover

TOKEN = os.getenv("COVER_MATCHER_TOKEN", "")
MAX_CANDIDATES = int(os.getenv("COVER_MATCHER_MAX_CANDIDATES", "40"))
MAX_PHOTOS = int(os.getenv("COVER_MATCHER_MAX_PHOTOS", "10"))
MAX_IMAGE_BYTES = int(os.getenv("COVER_MATCHER_MAX_IMAGE_BYTES", str(8 * 1024 * 1024)))

if not TOKEN:
    raise RuntimeError("COVER_MATCHER_TOKEN is required")

CONFIG = MatchConfig(
    candidate_max_dim=int(os.getenv("COVER_MATCHER_CANDIDATE_MAX_DIM", "700")),
    target_max_dim=int(os.getenv("COVER_MATCHER_TARGET_MAX_DIM", "1100")),
    max_features=int(os.getenv("COVER_MATCHER_MAX_FEATURES", "4000")),
    ratio_test=float(os.getenv("COVER_MATCHER_RATIO_TEST", "0.75")),
    ransac_threshold=float(os.getenv("COVER_MATCHER_RANSAC_THRESHOLD", "5.0")),
    min_inliers=int(os.getenv("COVER_MATCHER_MIN_INLIERS", "10")),
    min_inlier_ratio=float(os.getenv("COVER_MATCHER_MIN_INLIER_RATIO", "0.2")),
    min_area_fraction=float(os.getenv("COVER_MATCHER_MIN_AREA_FRACTION", "0.003")),
    max_area_fraction=float(os.getenv("COVER_MATCHER_MAX_AREA_FRACTION", "4.0")),
    min_coverage=float(os.getenv("COVER_MATCHER_MIN_COVERAGE", "0.025")),
)

app = FastAPI(title="Bayt Al Hikmah cover matcher", docs_url=None, redoc_url=None)


class CandidateImage(BaseModel):
    id: str = Field(min_length=1, max_length=200)
    image: str = Field(min_length=1)


class MatchRequest(BaseModel):
    photo: str | None = None
    photos: list[str] | None = Field(default=None, max_length=MAX_PHOTOS)
    candidates: list[CandidateImage] = Field(min_length=1, max_length=MAX_CANDIDATES)


class NormalizeRequest(BaseModel):
    image: str = Field(min_length=1)
    reconstruct_palette: bool = False


def _decode_base64(value: str) -> bytes:
    if value.startswith("data:") and "," in value:
        value = value.split(",", 1)[1]

    try:
        return base64.b64decode(value, validate=False)
    except (binascii.Error, ValueError) as exception:
        raise HTTPException(status_code=422, detail="Invalid base64 image.") from exception


def _load_image(value: str) -> bytes:
    data = _decode_base64(value)

    if not data:
        raise HTTPException(status_code=422, detail="Empty image.")

    if len(data) > MAX_IMAGE_BYTES:
        raise HTTPException(status_code=413, detail="Image is too large.")

    return data


@app.get("/healthz")
def health() -> dict:
    return {
        "ok": True,
        "matcher": "sift-ransac-homography",
        "normalizer": "illumination-flat-field-percentile-levels",
        "min_inliers": CONFIG.min_inliers,
    }


@app.post("/normalize")
def normalize(request: NormalizeRequest, authorization: str = Header(default="")) -> dict:
    if not hmac.compare_digest(authorization, f"Bearer {TOKEN}"):
        raise HTTPException(status_code=401, detail="Invalid or missing cover matcher token.")

    data = _load_image(request.image)
    buffer = np.frombuffer(data, dtype=np.uint8)
    decoded = cv2.imdecode(buffer, cv2.IMREAD_UNCHANGED)

    if decoded is None or decoded.size == 0:
        raise HTTPException(status_code=422, detail="Invalid image.")

    if decoded.shape[0] * decoded.shape[1] > 40_000_000:
        raise HTTPException(status_code=413, detail="Image dimensions are too large.")

    try:
        config = NormalizeConfig(reconstruct_palette=request.reconstruct_palette)
        normalized, palette_size = normalize_cover(decoded, config)
        encoded, mime, extension = encode_normalized(normalized)
    except ValueError as exception:
        raise HTTPException(status_code=422, detail=str(exception)) from exception

    return {
        "image": base64.b64encode(encoded).decode("ascii"),
        "mime": mime,
        "extension": extension,
        "reconstructed": palette_size is not None,
        "palette_size": palette_size,
    }


@app.post("/match")
def match(request: MatchRequest, authorization: str = Header(default="")) -> dict:
    if not hmac.compare_digest(authorization, f"Bearer {TOKEN}"):
        raise HTTPException(status_code=401, detail="Invalid or missing cover matcher token.")

    encoded_photos = request.photos if request.photos else ([request.photo] if request.photo else [])

    if not encoded_photos:
        raise HTTPException(status_code=422, detail="At least one photo is required.")

    photos = [_load_image(value) for value in encoded_photos]
    candidates: list[tuple[str, bytes]] = []

    for candidate in request.candidates:
        candidates.append((candidate.id, _load_image(candidate.image)))

    try:
        result = match_images_many(photos, candidates, CONFIG)
    except ValueError as exception:
        raise HTTPException(status_code=422, detail=str(exception)) from exception

    return {
        **result,
        "config": {
            "min_inliers": CONFIG.min_inliers,
            "min_inlier_ratio": CONFIG.min_inlier_ratio,
        },
    }
