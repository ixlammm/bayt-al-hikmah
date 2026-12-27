"""Book cover matching using SIFT features and a RANSAC homography.

A candidate cover is searched inside a Telegram photo. The photo may contain
several books, while the candidate may itself contain more than just the cover
(for example a set of spines next to the book). Everything is decoded and
matched in grayscale so the same cover with different coloured sections still
matches. SIFT keypoints are matched with Lowe's ratio test and a homography is
fitted with RANSAC; the homography weeds out accidental matches and handles
scale, rotation, blur and perspective.
"""

from __future__ import annotations

from dataclasses import dataclass
import math
from typing import Any

import cv2
import numpy as np


@dataclass(frozen=True)
class MatchConfig:
    candidate_max_dim: int = 700
    target_max_dim: int = 1100
    max_features: int = 4000
    ratio_test: float = 0.75
    ransac_threshold: float = 5.0
    min_inliers: int = 10
    min_inlier_ratio: float = 0.2
    min_area_fraction: float = 0.003
    max_area_fraction: float = 4.0
    min_coverage: float = 0.025


@dataclass
class _Features:
    keypoints: tuple
    descriptors: np.ndarray | None
    gray: np.ndarray


def _decode(image_bytes: bytes) -> np.ndarray | None:
    if not image_bytes:
        return None

    buffer = np.frombuffer(image_bytes, dtype=np.uint8)
    return cv2.imdecode(buffer, cv2.IMREAD_GRAYSCALE)


def _image_quality(image: np.ndarray) -> dict[str, Any]:
    """Score how suitable an image is as a clean book cover."""
    height, width = image.shape[:2]

    if width <= 0 or height <= 0:
        return {"quality": 0.0, "width": int(width), "height": int(height)}

    resolution = min(1.0, math.sqrt(width * height) / 700.0)
    ratio = width / height
    aspect = max(0.0, 1.0 - abs(ratio - 0.72) / 0.35)

    border_w = max(1, int(width * 0.08))
    border_h = max(1, int(height * 0.08))
    border = np.concatenate(
        [
            image[:border_h, :].ravel(),
            image[-border_h:, :].ravel(),
            image[:, :border_w].ravel(),
            image[:, -border_w:].ravel(),
        ]
    )
    white_fraction = float(np.mean(border >= 240)) if border.size else 0.0
    clean = max(0.0, 1.0 - white_fraction / 0.7)
    quality = 0.55 * resolution + 0.25 * aspect + 0.20 * clean

    return {
        "quality": round(float(quality), 4),
        "width": int(width),
        "height": int(height),
    }


def _resize(image: np.ndarray, max_dim: int, allow_upscale: bool = False) -> np.ndarray:
    height, width = image.shape[:2]
    if height == 0 or width == 0:
        return image

    scale = max_dim / max(height, width)

    if scale < 1:
        interpolation = cv2.INTER_AREA
    elif allow_upscale and scale > 1:
        # Upscaling very small photos quickly explodes the SIFT cost; a cover
        # that is only a few pixels wide cannot be matched reliably anyway.
        scale = min(scale, 2.5)
        interpolation = cv2.INTER_CUBIC
    else:
        return image

    return cv2.resize(
        image,
        (max(1, int(round(width * scale))), max(1, int(round(height * scale)))),
        interpolation=interpolation,
    )


def _describe(
    image: np.ndarray,
    max_dim: int,
    config: MatchConfig,
    allow_upscale: bool = False,
) -> _Features:
    image = _resize(image, max_dim, allow_upscale=allow_upscale)
    clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
    gray = clahe.apply(image)
    sift = cv2.SIFT_create(
        nfeatures=config.max_features,
        contrastThreshold=0.02,
        edgeThreshold=12,
    )
    keypoints, descriptors = sift.detectAndCompute(gray, None)

    if descriptors is not None and len(descriptors):
        # RootSIFT: L1 normalise then sqrt, which improves matching stability.
        descriptors = descriptors / (descriptors.sum(axis=1, keepdims=True) + 1e-7)
        descriptors = np.sqrt(descriptors).astype(np.float32)

    return _Features(
        keypoints=tuple(keypoints or ()),
        descriptors=descriptors,
        gray=gray,
    )


def _empty_result(matched: bool = False) -> dict[str, Any]:
    return {
        "matched": matched,
        "score": 0.0,
        "inliers": 0,
        "good_matches": 0,
        "inlier_ratio": 0.0,
        "correlation": 0.0,
        "coverage": 0.0,
        "area_fraction": 0.0,
    }


def _correlation(
    candidate: _Features,
    target: _Features,
    homography: np.ndarray,
    inlier_points: np.ndarray,
) -> float:
    """Compare the matched part of the candidate with the warped target."""
    try:
        height, width = candidate.gray.shape[:2]
        target_height, target_width = target.gray.shape[:2]
        inverse = np.linalg.inv(homography)
        warped = cv2.warpPerspective(target.gray, inverse, (width, height))
        target_mask = cv2.warpPerspective(
            np.full((target_height, target_width), 255, np.uint8),
            inverse,
            (width, height),
        )

        # Restrict to the region around the matched keypoints. A candidate may
        # contain spines or other books that are absent from the photo.
        hull = cv2.convexHull(inlier_points.astype(np.float32))
        x, y, roi_width, roi_height = cv2.boundingRect(hull)
        margin_x = max(4, int(width * 0.04))
        margin_y = max(4, int(height * 0.04))
        left = max(0, x - margin_x)
        top = max(0, y - margin_y)
        right = min(width, x + roi_width + margin_x)
        bottom = min(height, y + roi_height + margin_y)

        if right - left < 4 or bottom - top < 4:
            return 0.0

        candidate_roi = candidate.gray[top:bottom, left:right]
        warped_roi = warped[top:bottom, left:right]
        valid = target_mask[top:bottom, left:right] > 0

        if int(valid.sum()) < 20:
            return 0.0

        a = cv2.resize(candidate_roi, (64, 64), interpolation=cv2.INTER_AREA)
        b = cv2.resize(warped_roi, (64, 64), interpolation=cv2.INTER_AREA)
        mask = cv2.resize(valid.astype(np.float32), (64, 64), interpolation=cv2.INTER_AREA) > 0.5

        if int(mask.sum()) < 20:
            return 0.0

        a_gray = a.astype(np.float32)[mask]
        b_gray = b.astype(np.float32)[mask]
        a_gray -= a_gray.mean()
        b_gray -= b_gray.mean()
        denominator = float(np.linalg.norm(a_gray) * np.linalg.norm(b_gray))

        if denominator <= 1e-6:
            return 0.0

        return float(np.clip(np.dot(a_gray, b_gray) / denominator, -1.0, 1.0))
    except Exception:
        return 0.0


def match_features(
    candidate: _Features,
    target: _Features,
    config: MatchConfig,
) -> dict[str, Any]:
    if (
        candidate.descriptors is None
        or target.descriptors is None
        or len(candidate.descriptors) < 8
        or len(target.descriptors) < 8
    ):
        return _empty_result()

    cv2.setRNGSeed(0)
    matcher = cv2.FlannBasedMatcher(
        dict(algorithm=1, trees=5),
        dict(checks=50),
    )

    try:
        knn = matcher.knnMatch(candidate.descriptors, target.descriptors, k=2)
    except cv2.error:
        return _empty_result()

    good = []

    for pair in knn:
        if len(pair) < 2:
            continue
        first, second = pair
        if first.distance < config.ratio_test * second.distance:
            good.append(first)

    if len(good) < 8:
        result = _empty_result()
        result["good_matches"] = len(good)
        return result

    source = np.float32([candidate.keypoints[m.queryIdx].pt for m in good]).reshape(-1, 1, 2)
    destination = np.float32([target.keypoints[m.trainIdx].pt for m in good]).reshape(-1, 1, 2)

    homography, mask = cv2.findHomography(source, destination, cv2.RANSAC, config.ransac_threshold)

    if homography is None or mask is None:
        result = _empty_result()
        result["good_matches"] = len(good)
        return result

    inlier_mask = mask.ravel().astype(bool)
    inliers = int(inlier_mask.sum())

    if inliers < 4:
        result = _empty_result()
        result["good_matches"] = len(good)
        result["inliers"] = inliers
        result["inlier_ratio"] = round(inliers / len(good), 4)
        return result

    candidate_height, candidate_width = candidate.gray.shape[:2]
    target_height, target_width = target.gray.shape[:2]
    corners = np.float32(
        [
            [0, 0],
            [candidate_width, 0],
            [candidate_width, candidate_height],
            [0, candidate_height],
        ]
    ).reshape(-1, 1, 2)

    projected = cv2.perspectiveTransform(corners, homography)
    projected = projected.reshape(-1, 2)

    if not np.isfinite(projected).all():
        result = _empty_result()
        result["good_matches"] = len(good)
        result["inliers"] = inliers
        return result

    area = abs(float(cv2.contourArea(projected.astype(np.float32))))
    convex = bool(cv2.isContourConvex(projected.astype(np.float32).reshape(-1, 1, 2)))
    area_fraction = area / max(1.0, float(target_width * target_height))

    inlier_points = source[inlier_mask].reshape(-1, 2)
    if len(inlier_points) >= 3:
        hull_area = abs(float(cv2.contourArea(cv2.convexHull(inlier_points.astype(np.float32)))))
        coverage = hull_area / max(1.0, float(candidate_width * candidate_height))
    else:
        coverage = 0.0

    correlation = _correlation(candidate, target, homography, inlier_points)
    inlier_ratio = inliers / len(good)

    # A plausible match needs enough geometrically consistent features, a
    # non-degenerate convex projection of the candidate and a sane size inside
    # the photo. A shared calligraphy or frame alone does not meet these.
    plausible_quad = (
        projected[:, 0].min() >= -target_width
        and projected[:, 0].max() <= 2 * target_width
        and projected[:, 1].min() >= -target_height
        and projected[:, 1].max() <= 2 * target_height
    )

    matched = (
        inliers >= config.min_inliers
        and inlier_ratio >= config.min_inlier_ratio
        and convex
        and plausible_quad
        and config.min_area_fraction <= area_fraction <= config.max_area_fraction
        and coverage >= config.min_coverage
    )

    score = inliers * (0.5 + 0.5 * max(0.0, correlation))

    return {
        "matched": bool(matched),
        "score": round(float(score), 4),
        "inliers": inliers,
        "good_matches": len(good),
        "inlier_ratio": round(float(inlier_ratio), 4),
        "correlation": round(float(correlation), 4),
        "coverage": round(float(coverage), 4),
        "area_fraction": round(float(area_fraction), 4),
    }


def match_images(
    photo_bytes: bytes,
    candidates: list[tuple[str, bytes]],
    config: MatchConfig | None = None,
) -> dict[str, Any]:
    return match_images_many([photo_bytes], candidates, config)


def match_images_many(
    photo_bytes_list: list[bytes],
    candidates: list[tuple[str, bytes]],
    config: MatchConfig | None = None,
) -> dict[str, Any]:
    """Match every candidate against the photo(s) and return the best one.

    Photos are tried in order for each candidate; the first photo with a
    geometry-consistent match is used for that candidate. Candidates are
    ranked by cover quality weighted by match strength.
    """
    config = config or MatchConfig()

    if not photo_bytes_list:
        raise ValueError("At least one photo is required.")

    targets = []

    for photo_bytes in photo_bytes_list:
        photo = _decode(photo_bytes)

        if photo is None:
            continue

        targets.append(_describe(photo, config.target_max_dim, config, allow_upscale=True))

    if not targets:
        raise ValueError("The photo could not be decoded.")

    matches: list[dict[str, Any]] = []
    best: dict[str, Any] | None = None
    best_rank = -1.0

    for candidate_id, image_bytes in candidates:
        candidate_image = _decode(image_bytes)

        if candidate_image is None:
            result = _empty_result()
            result.update({"quality": 0.0, "width": 0, "height": 0, "photo_index": -1})
            result["id"] = candidate_id
            matches.append(result)
            continue

        quality = _image_quality(candidate_image)
        candidate = _describe(candidate_image, config.candidate_max_dim, config, allow_upscale=True)
        result = _empty_result()
        photo_index = -1

        for index, target in enumerate(targets):
            attempt = match_features(candidate, target, config)

            if attempt["matched"]:
                if not result["matched"] or attempt["inliers"] > result["inliers"]:
                    result = attempt
                    photo_index = index

                if (
                    attempt["inliers"] >= 30
                    and attempt["inlier_ratio"] >= 0.35
                    and attempt["correlation"] >= 0.4
                ):
                    break
            elif not result["matched"] and attempt["inliers"] > result["inliers"]:
                result = attempt
                photo_index = index

        result.update(quality)
        result["photo_index"] = photo_index
        result["id"] = candidate_id
        matches.append(result)

        if result["matched"]:
            strength = result["inliers"] / (result["inliers"] + 40.0)
            rank = result["quality"] * strength

            if rank > best_rank:
                best_rank = rank
                best = result

    return {
        "best": best,
        "matches": matches,
    }
