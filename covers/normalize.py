"""Brightness, illumination, and palette reconstruction for imported covers.

Dark photos are lifted while keeping blacks deep, and a smooth illumination
field is removed so the whole cover ends up with a consistent brightness
instead of a bright side and a shadowed side. Covers are then tone-stretched
between robust percentiles so gold/red details look consistent across books.
Low-colour graphic covers are detected and rebuilt from a small crisp palette
with smooth, anti-aliased edges so they stay clear when displayed.
"""

from __future__ import annotations

from dataclasses import dataclass

import cv2
import numpy as np


@dataclass(frozen=True)
class NormalizeConfig:
    flatten_strength: float = 0.65
    flatten_sigma: float = 0.18
    black_percentile: float = 2.0
    white_percentile: float = 98.0
    target_black: float = 8.0
    target_white: float = 244.0
    target_median: float = 64.0
    min_contrast_span: float = 40.0
    saturation: float = 1.12
    saturation_luminance_power: float = 0.7
    reconstruct_palette: bool = False
    palette_min_coverage: float = 0.90
    palette_max_entropy: float = 3.7
    palette_clusters: int = 7
    background_merge_distance: float = 25.0
    background_chroma_distance: float = 15.0
    background_max_lift: float = 70.0
    background_min_area: float = 0.15
    background_min_component: float = 0.04
    background_smooth_spatial: float = 8.0
    background_smooth_color: float = 40.0
    background_min_contrast: float = 60.0
    background_neutral_chroma: float = 12.0
    background_neutral_max_luminance: float = 24.0
    palette_contrast_boost: float = 1.5
    palette_chroma_boost: float = 1.12
    remove_noise: bool = True
    noise_core_area: int = 150
    noise_min_area: int = 5
    noise_proximity_radius_x: int = 50
    noise_proximity_radius_y: int = 18
    reconstruct_max_dim: int = 1600
    reconstruct_max_scale: float = 2.0
    palette_edge_power: float = 4.0


def _illumination_gain(luminance: np.ndarray, config: NormalizeConfig) -> np.ndarray:
    """Return a smooth gain map that evens out uneven lighting."""
    height, width = luminance.shape[:2]
    small_width = max(16, round(width / 8))
    small_height = max(16, round(height / 8))
    small = cv2.resize(
        luminance,
        (small_width, small_height),
        interpolation=cv2.INTER_AREA,
    )
    sigma = max(small_width, small_height) * config.flatten_sigma
    illumination = cv2.GaussianBlur(
        small,
        (0, 0),
        sigmaX=sigma,
        sigmaY=sigma,
        borderType=cv2.BORDER_REFLECT,
    )
    illumination = cv2.resize(
        illumination,
        (width, height),
        interpolation=cv2.INTER_LINEAR,
    )
    mean = float(illumination.mean())
    gain = np.power(mean / np.maximum(illumination, 4.0), config.flatten_strength)

    return np.clip(gain, 0.55, 1.9).astype(np.float32)


def normalize_image(image: np.ndarray, config: NormalizeConfig = NormalizeConfig()) -> np.ndarray:
    return normalize_cover(image, config)[0]


def normalize_cover(
    image: np.ndarray,
    config: NormalizeConfig = NormalizeConfig(),
) -> tuple[np.ndarray, int | None]:
    if image is None or image.size == 0:
        raise ValueError("Empty image.")

    if image.dtype != np.uint8:
        image = np.clip(image, 0, 255).astype(np.uint8)

    alpha: np.ndarray | None = None
    grayscale = False

    if image.ndim == 2:
        bgr = cv2.cvtColor(image, cv2.COLOR_GRAY2BGR)
        grayscale = True
    elif image.ndim == 3 and image.shape[2] == 4:
        alpha = image[:, :, 3]
        bgr = image[:, :, :3]
    elif image.ndim == 3 and image.shape[2] == 3:
        bgr = image
    elif image.ndim == 3 and image.shape[2] == 1:
        bgr = cv2.cvtColor(image[:, :, 0], cv2.COLOR_GRAY2BGR)
        grayscale = True
    else:
        raise ValueError("Unsupported image shape.")

    lab = cv2.cvtColor(bgr, cv2.COLOR_BGR2LAB).astype(np.float32)
    luminance = lab[:, :, 0]
    original_luminance_mean = max(float(luminance.mean()), 1.0)

    if config.flatten_strength > 0:
        luminance = luminance * _illumination_gain(luminance, config)

    low = float(np.percentile(luminance, config.black_percentile))
    high = float(np.percentile(luminance, config.white_percentile))
    span = high - low

    if span < config.min_contrast_span:
        midpoint = (low + high) / 2.0
        half_span = config.min_contrast_span / 2.0
        low = midpoint - half_span
        high = midpoint + half_span
        span = high - low

    normalized = np.clip((luminance - low) / max(span, 1e-3), 0.0, 1.0)
    stretched = config.target_black + normalized * (config.target_white - config.target_black)

    # Dark covers can still sit below a comfortable midtone after stretching;
    # lift them with a gamma curve while keeping black and white anchored.
    median = float(np.median(stretched))
    if config.target_median > config.target_black and median < config.target_median:
        value_span = config.target_white - config.target_black
        target_ratio = (config.target_median - config.target_black) / value_span
        current_ratio = max((median - config.target_black) / value_span, 1e-3)
        gamma = float(np.clip(np.log(target_ratio) / np.log(current_ratio), 0.45, 1.0))

        if gamma < 0.999:
            stretched = config.target_black + np.power(
                np.clip((stretched - config.target_black) / value_span, 0.0, 1.0),
                gamma,
            ) * value_span

    lab[:, :, 0] = np.clip(stretched, 0.0, 255.0)

    # Lifting a dark photo also makes its colours look washed out when chroma
    # stays fixed; scale chroma with the luminance lift so gold/red stay vivid.
    luminance_ratio = np.clip(
        max(float(stretched.mean()), 1.0) / original_luminance_mean,
        0.75,
        2.5,
    )
    chroma_scale = config.saturation * (
        luminance_ratio ** config.saturation_luminance_power
    )

    if abs(chroma_scale - 1.0) > 1e-3:
        lab[:, :, 1] = np.clip((lab[:, :, 1] - 128.0) * chroma_scale + 128.0, 0.0, 255.0)
        lab[:, :, 2] = np.clip((lab[:, :, 2] - 128.0) * chroma_scale + 128.0, 0.0, 255.0)

    result = cv2.cvtColor(np.clip(lab, 0.0, 255.0).astype(np.uint8), cv2.COLOR_LAB2BGR)
    palette_size: int | None = None

    if config.reconstruct_palette and detect_limited_palette(result, config):
        result, palette_size = reconstruct_limited_palette(result, config)

    if grayscale:
        result = cv2.cvtColor(result, cv2.COLOR_BGR2GRAY)

    if alpha is not None:
        if alpha.shape[:2] != result.shape[:2]:
            alpha = cv2.resize(
                alpha,
                (result.shape[1], result.shape[0]),
                interpolation=cv2.INTER_LINEAR,
            )

        result = cv2.cvtColor(result, cv2.COLOR_BGR2BGRA)
        result[:, :, 3] = alpha

    return result, palette_size


def _palette_metrics(image: np.ndarray, config: NormalizeConfig) -> tuple[float, float]:
    """Return (4-colour coverage, colour entropy) on a heavily smoothed copy."""
    height, width = image.shape[:2]
    small_width = 80
    small_height = max(16, round(height * small_width / max(width, 1)))
    small = cv2.resize(image, (small_width, small_height), interpolation=cv2.INTER_AREA)
    smoothed = cv2.GaussianBlur(small, (5, 5), 1.5)
    lab = cv2.cvtColor(smoothed, cv2.COLOR_BGR2LAB).astype(np.float32)
    pixels = lab.reshape(-1, 3)

    criteria = (cv2.TERM_CRITERIA_EPS + cv2.TERM_CRITERIA_MAX_ITER, 50, 0.2)
    _, _, centers = cv2.kmeans(pixels, 4, None, criteria, 4, cv2.KMEANS_PP_CENTERS)
    distances = np.linalg.norm(pixels[:, None, :] - centers[None, :, :], axis=2)
    coverage = float((distances.min(axis=1) < 18.0).mean())

    quantized = (smoothed // 32).astype(np.int32)
    codes = (quantized[:, :, 0] * 64 + quantized[:, :, 1] * 8 + quantized[:, :, 2]).ravel()
    counts = np.bincount(codes, minlength=512)
    probabilities = counts[counts > 0] / counts.sum()
    entropy = float(-(probabilities * np.log2(probabilities)).sum())

    return coverage, entropy


def detect_limited_palette(image: np.ndarray, config: NormalizeConfig) -> bool:
    """Detect covers that consist of a handful of flat/graphic colours."""
    coverage, entropy = _palette_metrics(image, config)

    return coverage >= config.palette_min_coverage and entropy <= config.palette_max_entropy


def _merge_foreground_colors(
    entries: list[tuple[int, np.ndarray, float]],
    background_luminance: float,
    hue_tolerance: float = 24.0,
) -> tuple[list[np.ndarray], dict[int, int]]:
    """Collapse same-hue foreground shades into one clean colour per ink."""
    groups: list[dict] = []
    cluster_groups: dict[int, int] = {}

    for index, color, weight in entries:
        chroma = float(np.hypot(color[1] - 128.0, color[2] - 128.0))
        hue = float(np.degrees(np.arctan2(color[2] - 128.0, color[1] - 128.0)))
        placed = False

        for group_index, group in enumerate(groups):
            same_side = (color[0] - background_luminance) * (group["luminance"] - background_luminance) > 0
            neutral = chroma < 10.0 and max(member[1] for member in group["members"]) < 10.0
            close_hue = chroma >= 10.0 and min(
                abs((hue - member[0] + 180.0) % 360.0 - 180.0)
                for member in group["members"]
                if member[1] >= 10.0
            ) <= hue_tolerance if any(member[1] >= 10.0 for member in group["members"]) else False

            if (neutral and same_side) or close_hue:
                group["members"].append((hue, chroma, color, index, weight))
                cluster_groups[index] = group_index
                placed = True
                break

        if not placed:
            cluster_groups[index] = len(groups)
            groups.append(
                {
                    "members": [(hue, chroma, color, index, weight)],
                    "luminance": float(color[0]),
                }
            )

    merged = []

    for group in groups:
        members = group["members"]
        neutral_group = max(member[1] for member in members) < 10.0

        if neutral_group:
            representative = max(
                members,
                key=lambda member: abs(float(member[2][0]) - background_luminance),
            )
        else:
            chromatic = [member for member in members if member[1] >= 10.0]
            representative = max(
                chromatic,
                key=lambda member: member[4] * member[1],
            )

        color = np.array(representative[2], dtype=np.float32)
        color[0] = np.clip(color[0], 0.0, 250.0)
        color[1] = np.clip(color[1], 0.0, 255.0)
        color[2] = np.clip(color[2], 0.0, 255.0)
        merged.append(color)

    return merged, cluster_groups


def _remove_foreground_noise(background_mask: np.ndarray, config: NormalizeConfig) -> np.ndarray:
    """Absorb isolated small foreground specks into the background."""
    foreground = (~background_mask).astype(np.uint8)
    count, components, stats, _ = cv2.connectedComponentsWithStats(foreground, connectivity=8)

    if count <= 1:
        return background_mask

    areas = stats[:, cv2.CC_STAT_AREA].astype(np.int64)
    areas[0] = 0
    core_ids = np.where(areas >= config.noise_core_area)[0]

    if len(core_ids) == 0:
        return background_mask

    core_mask = np.isin(components, core_ids).astype(np.uint8)
    radius_x = max(0, int(config.noise_proximity_radius_x))
    radius_y = max(0, int(config.noise_proximity_radius_y))

    if radius_x > 0 or radius_y > 0:
        kernel = cv2.getStructuringElement(
            cv2.MORPH_ELLIPSE,
            (radius_x * 2 + 1, radius_y * 2 + 1),
        )
        near_text = cv2.dilate(core_mask, kernel) > 0
    else:
        near_text = core_mask > 0

    near_ids = np.unique(components[near_text & (foreground > 0)])
    keep_ids = set(int(index) for index in core_ids)
    keep_ids.update(
        int(index)
        for index in near_ids
        if index > 0 and areas[index] >= config.noise_min_area
    )
    keep_mask = np.isin(components, list(keep_ids))
    noise_mask = (foreground > 0) & (~keep_mask)

    return background_mask | noise_mask


def _assign_clusters(pixels: np.ndarray, centers: np.ndarray) -> np.ndarray:
    labels = np.empty(len(pixels), dtype=np.uint8)

    for start in range(0, len(pixels), 200_000):
        chunk = pixels[start : start + 200_000]
        distances = ((chunk[:, None, :] - centers[None, :, :]) ** 2).sum(axis=2)
        labels[start : start + 200_000] = distances.argmin(axis=1)

    return labels


def reconstruct_limited_palette(
    image: np.ndarray,
    config: NormalizeConfig,
) -> tuple[np.ndarray, int | None]:
    """Unify the huge background areas to one high-contrast colour."""
    smoothed = cv2.pyrMeanShiftFiltering(
        image,
        config.background_smooth_spatial,
        config.background_smooth_color,
        maxLevel=1,
    )
    smooth_lab = cv2.cvtColor(smoothed, cv2.COLOR_BGR2LAB).astype(np.float32)
    pixels = smooth_lab.reshape(-1, 3)
    rng = np.random.default_rng(0)

    if len(pixels) > 30_000:
        sample = pixels[rng.choice(len(pixels), 30_000, replace=False)]
    else:
        sample = pixels

    criteria = (cv2.TERM_CRITERIA_EPS + cv2.TERM_CRITERIA_MAX_ITER, 40, 0.25)
    _, _, centers = cv2.kmeans(sample, config.palette_clusters, None, criteria, 4, cv2.KMEANS_PP_CENTERS)
    centers = centers.astype(np.float32)
    labels = _assign_clusters(pixels, centers).reshape(image.shape[:2])

    denoised = cv2.bilateralFilter(image, 5, 25, 5)
    lab = cv2.cvtColor(denoised, cv2.COLOR_BGR2LAB).astype(np.float32)

    areas = np.bincount(labels.ravel(), minlength=config.palette_clusters).astype(np.float64)
    areas /= max(areas.sum(), 1.0)
    dominant = int(np.argmax(areas))

    # Merge every cluster with a close colour into the dominant background.
    # Also fold in large-ish lighter/darker texture variations that keep the
    # background's hue (e.g. leather highlights) without touching the text.
    background_reference = centers[dominant]
    background_group = []

    for index in range(config.palette_clusters):
        distance = float(np.linalg.norm(centers[index] - background_reference))
        chroma_distance = float(np.linalg.norm(centers[index][1:] - background_reference[1:]))
        luminance_lift = float(centers[index][0] - background_reference[0])

        if (
            distance <= config.background_merge_distance
            or (
                chroma_distance <= config.background_chroma_distance
                and abs(luminance_lift) <= config.background_max_lift
            )
        ):
            background_group.append(index)
    background_mask = np.isin(labels, background_group)
    background_area = float(background_mask.mean())

    component_count, _, stats, _ = cv2.connectedComponentsWithStats(
        background_mask.astype(np.uint8),
        connectivity=8,
    )
    largest_component = 0.0

    if component_count > 1:
        largest_component = float(stats[1:, cv2.CC_STAT_AREA].max()) / max(background_mask.size, 1)

    if (
        background_area < config.background_min_area
        or largest_component < config.background_min_component
    ):
        return image, None

    # Use the real (denoised) colour of the background pixels instead of the
    # mean-shift cluster mean, so the background hue stays faithful.
    background_lab = np.median(lab.reshape(-1, 3)[background_mask.ravel()], axis=0)

    if config.remove_noise:
        background_mask = _remove_foreground_noise(background_mask, config)

    # Estimate the text/foreground colour from strong edges and take the
    # brighter/darker tail so anti-aliased edge pixels don't mute the text.
    gray = cv2.cvtColor(denoised, cv2.COLOR_BGR2GRAY)
    gradient_x = cv2.Sobel(gray, cv2.CV_32F, 1, 0, ksize=3)
    gradient_y = cv2.Sobel(gray, cv2.CV_32F, 0, 1, ksize=3)
    magnitude = np.hypot(gradient_x, gradient_y)
    edge_mask = (magnitude >= np.percentile(magnitude, 85)) & (~background_mask)

    if int(edge_mask.sum()) < 100:
        edge_mask = ~background_mask

    if int(edge_mask.sum()) < 100:
        return image, None

    edge_luminance = lab[edge_mask][:, 0]
    background_luminance = float(background_lab[0])
    light_text = float(np.median(edge_luminance)) >= background_luminance
    foreground_luminance = float(
        np.percentile(edge_luminance, 75) if light_text else np.percentile(edge_luminance, 25)
    )

    # Only shift the background luminance when the text contrast is too weak;
    # otherwise keep the cover's real colours unchanged.
    target_luminance = background_luminance
    contrast = config.background_min_contrast

    if light_text:
        limit = max(15.0, foreground_luminance - contrast)
        if background_luminance > limit:
            target_luminance = limit

        background_chroma = float(
            np.hypot(background_lab[1] - 128.0, background_lab[2] - 128.0)
        )

        if background_chroma <= config.background_neutral_chroma:
            # Neutral/dark grey backgrounds look muddy behind light text;
            # deepen them to a near-black so the text pops.
            target_luminance = min(target_luminance, config.background_neutral_max_luminance)
        else:
            # Keep coloured backgrounds rich; only deepen them slightly.
            target_luminance = min(target_luminance, max(28.0, background_luminance * 0.9))
    else:
        limit = min(245.0, foreground_luminance + contrast)
        if background_luminance < limit:
            target_luminance = limit

        if background_luminance >= 180.0:
            target_luminance = max(target_luminance, 232.0)

    chosen_background = np.array(
        [
            np.clip(target_luminance, 0.0, 255.0),
            background_lab[1],
            background_lab[2],
        ],
        dtype=np.float32,
    )

    foreground_colors = []

    for index in range(config.palette_clusters):
        if index in background_group:
            continue

        cluster_pixels = lab.reshape(-1, 3)[(labels == index).ravel()]

        if len(cluster_pixels) < 20:
            center = centers[index]
        else:
            # Use the pixels furthest from the background and then the most
            # chromatic among them: this avoids both background-mixed edge
            # blends and washed-out highlight pixels, keeping true gold/yellow.
            distance_from_background = np.linalg.norm(
                cluster_pixels - background_lab[None, :],
                axis=1,
            )
            far = cluster_pixels[
                distance_from_background >= np.percentile(distance_from_background, 50)
            ]
            far_chroma = np.linalg.norm(far[:, 1:] - 128.0, axis=1)
            keep = far_chroma >= np.percentile(far_chroma, 75)
            center = np.median(far[keep], axis=0)

        # Push foreground colours away from the background luminance and keep
        # their chroma vivid so text stays clearly visible on the cover.
        background_value = float(chosen_background[0])
        delta = float(center[0]) - background_value
        target = float(np.clip(background_value + delta * config.palette_contrast_boost, 0.0, 255.0))
        chroma_scale = config.palette_chroma_boost

        if target > float(center[0]):
            chroma_scale *= (max(target, 1.0) / max(float(center[0]), 1.0)) ** 0.5

        boosted = np.array(
            [
                target,
                np.clip(128.0 + (center[1] - 128.0) * chroma_scale, 0.0, 255.0),
                np.clip(128.0 + (center[2] - 128.0) * chroma_scale, 0.0, 255.0),
            ],
            dtype=np.float32,
        )
        foreground_colors.append((index, boosted, float(areas[index])))

    grouped_foreground, cluster_groups = _merge_foreground_colors(
        foreground_colors,
        float(chosen_background[0]),
    )

    # Each original cluster keeps its own identity for pixel classification,
    # but paints with the merged colour of its hue group so text is one colour.
    rendered_palette = np.empty((config.palette_clusters, 3), dtype=np.float32)

    for index in range(config.palette_clusters):
        if index in background_group:
            rendered_palette[index] = chosen_background
        else:
            group_index = cluster_groups.get(index, 0)
            rendered_palette[index] = grouped_foreground[group_index]

    height, width = image.shape[:2]
    scale = max(1.0, min(config.reconstruct_max_scale, config.reconstruct_max_dim / max(height, width)))
    target_width = max(1, round(width * scale))
    target_height = max(1, round(height * scale))

    if target_width == width and target_height == height:
        upscaled = lab
    else:
        upscaled = cv2.resize(lab, (target_width, target_height), interpolation=cv2.INTER_CUBIC)

    palette_bgr = cv2.cvtColor(
        np.clip(rendered_palette, 0, 255).reshape(1, config.palette_clusters, 3).astype(np.uint8),
        cv2.COLOR_LAB2BGR,
    ).reshape(config.palette_clusters, 3).astype(np.float32)

    flat = upscaled.reshape(-1, 3)
    rendered = np.empty((len(flat), 3), dtype=np.float32)

    for start in range(0, len(flat), 200_000):
        chunk = flat[start : start + 200_000]
        distances = ((chunk[:, None, :] - centers[None, :, :]) ** 2).sum(axis=2)
        rendered[start : start + 200_000] = palette_bgr[distances.argmin(axis=1)]

    rendered_image = rendered.reshape(target_height, target_width, 3)
    background_alpha = cv2.resize(
        background_mask.astype(np.float32),
        (target_width, target_height),
        interpolation=cv2.INTER_CUBIC if (target_width != width or target_height != height) else cv2.INTER_LINEAR,
    )
    background_alpha = np.clip(background_alpha, 0.0, 1.0)[:, :, None]
    chosen_bgr = cv2.cvtColor(
        np.clip(chosen_background, 0, 255).reshape(1, 1, 3).astype(np.uint8),
        cv2.COLOR_LAB2BGR,
    ).reshape(1, 1, 3).astype(np.float32)
    result = rendered_image * (1.0 - background_alpha) + chosen_bgr * background_alpha
    result = np.clip(result, 0, 255).astype(np.uint8)

    return result, 1 + len(grouped_foreground)


def encode_normalized(image: np.ndarray, quality: int = 92) -> tuple[bytes, str, str]:
    """Encode normalized image, keeping PNG for images with transparency."""
    if image.ndim == 3 and image.shape[2] == 4:
        ok, buffer = cv2.imencode(".png", image, [cv2.IMWRITE_PNG_COMPRESSION, 6])
        mime, extension = "image/png", "png"
    else:
        ok, buffer = cv2.imencode(
            ".jpg",
            image,
            [cv2.IMWRITE_JPEG_QUALITY, quality, cv2.IMWRITE_JPEG_OPTIMIZE, 1],
        )
        mime, extension = "image/jpeg", "jpg"

    if not ok:
        raise ValueError("Could not encode normalized image.")

    return buffer.tobytes(), mime, extension
