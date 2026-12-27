#!/usr/bin/env python3
"""
Find the written lines on a book cover and upscale them.

Input is either a cover crop (e.g. `out/cover_01.jpg` from
detect_book_covers.py) or a full photo with `--from-photo`, in which case the
best cover is detected and straightened first.

Pipeline:

  1. Bright thin strokes are extracted with a white top-hat on a
     contrast-normalised luminance channel and thresholded (Otsu).  Gold and
     cream lettering on a dark leather field ends up as clean ink; the leather
     grain does not.
  2. The ornate frame is dropped: the content box is the region inside the
     innermost strong horizontal/vertical lines of the border band.
  3. Ink components are grouped into lines with a union-find (vertical overlap
     for diacritics, horizontal proximity for letters/words), then each line's
     extent is refined against a lower threshold so faint letters are not cut.
  4. Lines are filtered by size, aspect, component count and ink density, so
     emblems and frame fragments are left out.
  5. Every line is cropped with padding and upscaled 4x: by Real-ESRGAN through
     cv2.dnn when a model file is available (models/realesr-general-x4v3.onnx,
     ~5 MB, BSD-3-Clause), otherwise with Lanczos + CLAHE + unsharp masking.

Usage:
    python3 detect_writings.py out/cover_01.jpg -o out/writings
    python3 detect_writings.py test.jpg --from-photo -o out/writings
    python3 detect_writings.py out/cover_01.jpg -o out/writings --scale 4
    python3 detect_writings.py out/cover_01.jpg -o out/writings --classical

Outputs:
    writing_01.png ...  one upscaled image per detected line, top to bottom
    writings_sheet.jpg  all lines stacked into one image
    writings.json       line boxes, scores and crop sizes
    writings_debug.jpg  the cover with the detected lines outlined

Requires: opencv-python(-headless), numpy
"""

from __future__ import annotations

import argparse
import json
import math
import sys
from dataclasses import dataclass
from pathlib import Path

import cv2
import numpy as np

try:  # cover detection is optional, only used by --from-photo
    from detect_book_covers import Params as CoverParams
    from detect_book_covers import detect as detect_covers
    from detect_book_covers import warp_cover
except Exception:  # pragma: no cover - standalone use
    detect_covers = None
    warp_cover = None


# ---------------------------------------------------------------------------
# Configuration
# ---------------------------------------------------------------------------

@dataclass
class Params:
    scale: int = 4                 # output magnification
    top_hat: int = 15              # kernel for thin bright strokes
    otsu_scale: float = 1.0        # threshold multiplier (lower = more ink)
    frame_margin: float = 0.20     # search the border band within this share
    detect_height: int = 620        # detection runs at this height
    min_line_height: int = 9
    max_line_height_frac: float = 0.14
    min_line_width_frac: float = 0.11
    min_aspect: float = 1.9
    min_parts: int = 2
    max_fill: float = 0.62
    pad_x: float = 0.25            # padding, share of line height
    pad_y: float = 0.10
    sr_model: Path | None = None   # Real-ESRGAN ONNX; None = classical
    sr_tile: int = 320             # tile size for large crops


# ---------------------------------------------------------------------------
# Ink extraction and frame removal
# ---------------------------------------------------------------------------

def luminance(bgr: np.ndarray) -> np.ndarray:
    lab = cv2.cvtColor(bgr, cv2.COLOR_BGR2LAB)
    L = lab[:, :, 0]
    return cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8)).apply(L)


def ink_response(bgr: np.ndarray, p: Params) -> np.ndarray:
    """Local contrast map: bright strokes on dark, dark strokes on light."""
    return np.maximum(*_polarity_responses(bgr, p))


def _polarity_responses(bgr: np.ndarray, p: Params
                        ) -> tuple[np.ndarray, np.ndarray]:
    """Bright and dark stroke responses; hue does not matter, only contrast."""
    L = luminance(bgr)
    k = cv2.getStructuringElement(cv2.MORPH_RECT, (p.top_hat, p.top_hat))
    bright = cv2.morphologyEx(L, cv2.MORPH_TOPHAT, k)
    dark = cv2.morphologyEx(L, cv2.MORPH_BLACKHAT, k)
    return (cv2.GaussianBlur(bright, (3, 3), 0),
            cv2.GaussianBlur(dark, (3, 3), 0))


def ink_mask(bgr: np.ndarray, p: Params) -> np.ndarray:
    resp = ink_response(bgr, p)
    thr, _ = cv2.threshold(resp, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
    thr = max(6.0, thr * p.otsu_scale)
    ink = (resp > thr).astype(np.uint8) * 255
    return cv2.morphologyEx(ink, cv2.MORPH_CLOSE,
                            cv2.getStructuringElement(cv2.MORPH_RECT, (2, 2)))


def content_box(ink: np.ndarray, p: Params) -> tuple[int, int, int, int]:
    """Region inside the ornate border: innermost strong lines near the edges.

    Returns (x0, y0, x1, y1) with x1/y1 exclusive.
    """
    h, w = ink.shape
    ml = max(4, int(w * p.frame_margin))
    mt = max(4, int(h * p.frame_margin))
    on = ink > 0

    def inner(lines: list[int], lo: int, hi: int) -> int:
        if not lines:
            return lo
        return max(lo, max(lines) + 1) if lines else lo

    col = on.mean(axis=0)
    row = on.mean(axis=1)
    left = [x for x in range(0, ml) if col[x] > 0.45]
    right = [x for x in range(w - ml, w) if col[x] > 0.45]
    top = [y for y in range(0, mt) if row[y] > 0.45]
    bottom = [y for y in range(h - mt, h) if row[y] > 0.45]

    x0 = max(left) + 2 if left else int(w * 0.08)
    x1 = min(right) - 2 if right else w - int(w * 0.08)
    y0 = max(top) + 2 if top else int(h * 0.08)
    y1 = min(bottom) - 2 if bottom else h - int(h * 0.08)
    x0, x1 = max(0, x0), min(w, x1)
    y0, y1 = max(0, y0), min(h, y1)
    if x1 - x0 < 0.3 * w or y1 - y0 < 0.3 * h:
        # frame not found: conservative fallback
        x0, x1 = int(w * 0.08), w - int(w * 0.08)
        y0, y1 = int(h * 0.08), h - int(h * 0.08)
    return x0, y0, x1, y1


# ---------------------------------------------------------------------------
# Line grouping
# ---------------------------------------------------------------------------

class UnionFind:
    def __init__(self, n: int):
        self.parent = list(range(n))

    def find(self, a: int) -> int:
        while self.parent[a] != a:
            self.parent[a] = self.parent[self.parent[a]]
            a = self.parent[a]
        return a

    def union(self, a: int, b: int) -> None:
        ra, rb = self.find(a), self.find(b)
        if ra != rb:
            self.parent[rb] = ra


def components_in_band(ink: np.ndarray, box: tuple[int, int, int, int],
                       p: Params) -> list[dict]:
    x0, y0, x1, y1 = box
    h_cover, w_cover = ink.shape
    sub = ink[y0:y1, x0:x1]
    n, lab, stats, _ = cv2.connectedComponentsWithStats(sub)
    dist = cv2.distanceTransform((sub > 0).astype(np.uint8),
                                 cv2.DIST_L2, 5)
    comps = []
    for i in range(1, n):
        x, y, ww, hh, area = stats[i]
        if area < 12 or area > 1800:
            continue
        if hh < 3 or hh > p.max_line_height_frac * h_cover:
            continue
        if ww > 0.45 * w_cover:
            continue
        # thick blobs are ornaments or emblems, not lettering
        stroke = 2.0 * float(dist[lab == i].max())
        if stroke > 10.0:
            continue
        comps.append(dict(x=x + x0, y=y + y0, w=ww, h=hh, area=int(area)))
    return comps


def group_lines(comps: list[dict], content_w: int) -> list[dict]:
    n = len(comps)
    if n == 0:
        return []
    uf = UnionFind(n)
    for i in range(n):
        a = comps[i]
        for j in range(i + 1, n):
            b = comps[j]
            top = max(a["y"], b["y"])
            bot = min(a["y"] + a["h"], b["y"] + b["h"])
            if bot - top < 0.35 * min(a["h"], b["h"]):
                continue
            # same baseline: centres must be close, not just boxes overlapping
            if abs((a["y"] + a["h"] / 2) - (b["y"] + b["h"] / 2)) > \
                    0.40 * max(a["h"], b["h"]):
                continue
            gap = max(0, max(a["x"], b["x"]) -
                      min(a["x"] + a["w"], b["x"] + b["w"]))
            if gap > 1.8 * max(a["h"], b["h"], 10):
                continue
            uf.union(i, j)

    groups: dict[int, list[int]] = {}
    for i in range(n):
        groups.setdefault(uf.find(i), []).append(i)

    lines = []
    for ids in groups.values():
        xs = [comps[i]["x"] for i in ids]
        ys = [comps[i]["y"] for i in ids]
        xe = [comps[i]["x"] + comps[i]["w"] for i in ids]
        ye = [comps[i]["y"] + comps[i]["h"] for i in ids]
        lines.append(dict(
            x=min(xs), y=min(ys), x1=max(xe), y1=max(ye),
            parts=len(ids), area=sum(comps[i]["area"] for i in ids)))
    for line in lines:
        line["w"] = line["x1"] - line["x"]
        line["h"] = line["y1"] - line["y"]
    return lines


def merge_adjacent(lines: list[dict], max_gap: int = 6) -> list[dict]:
    """Stitch fragments of the same line that the mask broke apart."""
    changed = True
    while changed:
        changed = False
        out: list[dict] = []
        for line in lines:
            merged = False
            for other in out:
                v_overlap = (min(line["y1"], other["y1"]) -
                             max(line["y"], other["y"]))
                h_gap = max(0, max(line["x"], other["x"]) -
                            min(line["x1"], other["x1"]))
                if v_overlap >= 0.45 * min(line["h"], other["h"]) and \
                        h_gap <= max_gap:
                    other.update(
                        x=min(other["x"], line["x"]),
                        y=min(other["y"], line["y"]),
                        x1=max(other["x1"], line["x1"]),
                        y1=max(other["y1"], line["y1"]),
                        parts=other["parts"] + line["parts"],
                        area=other["area"] + line["area"])
                    other["w"] = other["x1"] - other["x"]
                    other["h"] = other["y1"] - other["y"]
                    merged = True
                    changed = True
                    break
            if not merged:
                out.append(line)
        lines = out
    return lines


def trim_to_valleys(lines: list[dict], ink: np.ndarray,
                    box: tuple[int, int, int, int], density: float = 0.035,
                    pad: int = 2) -> list[dict]:
    """Pull every line box into its own row band.

    The ink density across the whole content width has clear valleys between
    text lines; using that profile keeps neighbouring lines and their
    descenders out of the crops.
    """
    x0, y0, x1, y1 = box
    prof = (ink[y0:y1, x0:x1] > 0).mean(axis=1)
    prof = cv2.GaussianBlur(prof.reshape(-1, 1), (1, 3), 0).ravel()
    lines = sorted(lines, key=lambda l: l["y"])
    for i, line in enumerate(lines):
        cy = int(np.clip((line["y"] + line["y1"]) / 2 - y0, 1,
                         len(prof) - 2))
        top = cy
        while top > 0 and prof[top - 1] > density:
            top -= 1
        bot = cy
        while bot < len(prof) - 1 and prof[bot + 1] > density:
            bot += 1
        if i > 0:
            top = max(top, lines[i - 1]["y1"] - y0)
        if i < len(lines) - 1:
            bot = min(bot, lines[i + 1]["y"] - y0)
        line["y"] = max(0, y0 + top - pad)
        line["y1"] = min(ink.shape[0], y0 + bot + 1 + pad)
        line["h"] = line["y1"] - line["y"]
    return lines


def refine_line(line: dict, top_hat: np.ndarray, thr: float,
                cover_w: int) -> dict:
    """Extend the box over faint letters using a lower threshold."""
    h, w = top_hat.shape
    y0 = max(0, line["y"])
    y1 = min(h, line["y1"])
    x0 = max(0, line["x"] - int(0.06 * line["h"]))
    x1 = min(w, line["x1"] + int(0.06 * line["h"]))
    if y1 - y0 < 2:
        return line
    band = top_hat[y0:y1, x0:x1].astype(np.float32)
    col = (band > thr * 0.55).mean(axis=0)
    cols = np.nonzero(col > 0.04)[0]
    if len(cols) == 0:
        return line
    # ignore isolated specks far from the dense part
    dense = np.nonzero(col > 0.18)[0]
    anchor = (int(np.median(dense)) if len(dense) else len(col) // 2)
    left = cols[cols <= anchor]
    right = cols[cols >= anchor]
    nx0 = x0 + int(left.min()) if len(left) else line["x"]
    nx1 = x0 + int(right.max()) + 1 if len(right) else line["x1"]
    line = dict(line)
    line["x"] = max(0, nx0)
    line["x1"] = min(w, nx1)
    line["w"] = line["x1"] - line["x"]
    return line


# ---------------------------------------------------------------------------
# Enhancement / upscaling
# ---------------------------------------------------------------------------

class Upscaler:
    def __init__(self, p: Params):
        self.p = p
        self.net = None
        if p.sr_model is not None and Path(p.sr_model).exists():
            try:
                self.net = cv2.dnn.readNetFromONNX(str(p.sr_model))
            except Exception as exc:  # pragma: no cover
                print(f"warning: cannot load {p.sr_model}: {exc}",
                      file=sys.stderr)
                self.net = None

    def __call__(self, crop: np.ndarray) -> np.ndarray:
        if self.net is not None:
            up = self._sr(crop)  # the ONNX model is fixed at 4x
            if self.p.scale != 4:
                up = cv2.resize(up, None, fx=self.p.scale / 4.0,
                                fy=self.p.scale / 4.0,
                                interpolation=cv2.INTER_AREA)
        else:
            up = cv2.resize(crop, None, fx=self.p.scale, fy=self.p.scale,
                            interpolation=cv2.INTER_LANCZOS4)
            up = self._classical(up)
        return up

    def _sr(self, crop: np.ndarray) -> np.ndarray:
        """Real-ESRGAN 4x, tiled so big lines do not exhaust memory."""
        h, w = crop.shape[:2]
        scale = 4
        tile = self.p.sr_tile
        out = np.zeros((h * scale, w * scale, 3), np.uint8)
        for y in range(0, h, tile):
            for x in range(0, w, tile):
                pad = 8
                y0, x0 = max(0, y - pad), max(0, x - pad)
                y1, x1 = min(h, y + tile + pad), min(w, x + tile + pad)
                part = crop[y0:y1, x0:x1]
                rgb = cv2.cvtColor(part, cv2.COLOR_BGR2RGB)
                blob = np.transpose(rgb.astype(np.float32) / 255.0,
                                    (2, 0, 1))[None]
                self.net.setInput(blob)
                pred = self.net.forward()[0].transpose(1, 2, 0)
                pred = np.clip(pred, 0.0, 1.0) * 255.0
                pred = cv2.cvtColor(pred.astype(np.uint8),
                                    cv2.COLOR_RGB2BGR)
                # drop the overlap
                oy, ox = (y - y0) * scale, (x - x0) * scale
                oh, ow = min(y1, y + tile) - y, min(x1, x + tile) - x
                piece = pred[oy:oy + oh * scale, ox:ox + ow * scale]
                out[y * scale:(y + oh) * scale,
                    x * scale:(x + ow) * scale] = piece
        return out

    def _classical(self, up: np.ndarray) -> np.ndarray:
        lab = cv2.cvtColor(up, cv2.COLOR_BGR2LAB)
        L, A, B = cv2.split(lab)
        L = cv2.createCLAHE(clipLimit=2.5, tileGridSize=(8, 8)).apply(L)
        blur = cv2.GaussianBlur(L, (0, 0), 1.1)
        L = cv2.addWeighted(L, 1.65, blur, -0.65, 0)
        up = cv2.cvtColor(cv2.merge([L, A, B]), cv2.COLOR_LAB2BGR)
        return up


def _feather_mask(h: int, w: int) -> np.ndarray:
    pad = max(2, int(0.06 * min(h, w)))
    pad = min(pad, max(1, (min(h, w) - 2) // 2))
    mask = np.zeros((h, w), np.float32)
    mask[pad:h - pad, pad:w - pad] = 1.0
    mask = cv2.GaussianBlur(mask, (0, 0), max(1.0, pad / 2.0))
    return mask[:, :, None]


def compose_enhanced_cover(cover: np.ndarray, upscaler: "Upscaler",
                           placements: list[tuple[tuple, np.ndarray]],
                           scale: int) -> np.ndarray:
    """Upscaled cover with every high-quality writing pasted back in place.

    The base is the whole cover passed through the same upscaler, so the
    background matches; each writing crop is blended over its box with a
    feathered edge, which keeps the seam invisible.
    """
    base = upscaler(cover)
    for (x0, y0, x1, y1), big in placements:
        tw, th = (x1 - x0) * scale, (y1 - y0) * scale
        if tw <= 0 or th <= 0:
            continue
        if big.shape[0] != th or big.shape[1] != tw:
            interp = cv2.INTER_AREA if big.shape[1] > tw else cv2.INTER_LANCZOS4
            big = cv2.resize(big, (tw, th), interpolation=interp)
        X0, Y0 = x0 * scale, y0 * scale
        if Y0 + th > base.shape[0] or X0 + tw > base.shape[1]:
            continue
        roi = base[Y0:Y0 + th, X0:X0 + tw].astype(np.float32)
        a = _feather_mask(th, tw)
        merged = big.astype(np.float32) * a + roi * (1.0 - a)
        base[Y0:Y0 + th, X0:X0 + tw] = np.clip(merged, 0, 255).astype(np.uint8)
    return base


def sharpen_lightly(img: np.ndarray) -> np.ndarray:
    blur = cv2.GaussianBlur(img, (0, 0), 1.0)
    return cv2.addWeighted(img, 1.18, blur, -0.18, 0)


# ---------------------------------------------------------------------------
# Detection
# ---------------------------------------------------------------------------

def merge_same_baseline(lines: list[dict], content_w: int,
                        factor: float = 3.0) -> list[dict]:
    """Join fragments of one line when the mask broke a faint word."""
    changed = True
    while changed:
        changed = False
        out: list[dict] = []
        for line in lines:
            merged = False
            for other in out:
                cy1 = line["y"] + line["h"] / 2
                cy2 = other["y"] + other["h"] / 2
                if abs(cy1 - cy2) > 0.35 * max(line["h"], other["h"]):
                    continue
                gap = max(0, max(line["x"], other["x"]) -
                          min(line["x1"], other["x1"]))
                if gap > factor * max(line["h"], other["h"], 10):
                    continue
                if max(line["x1"], other["x1"]) - \
                        min(line["x"], other["x"]) > 0.98 * content_w:
                    continue
                other.update(
                    x=min(other["x"], line["x"]),
                    y=min(other["y"], line["y"]),
                    x1=max(other["x1"], line["x1"]),
                    y1=max(other["y1"], line["y1"]),
                    parts=other["parts"] + line["parts"],
                    area=other["area"] + line["area"])
                other["w"] = other["x1"] - other["x"]
                other["h"] = other["y1"] - other["y"]
                merged = True
                changed = True
                break
            if not merged:
                out.append(line)
        lines = out
    return lines


def merge_overlapping_rows(lines: list[dict], content_w: int,
                           max_height: int) -> list[dict]:
    """Join fragments of one visual row (calligraphic titles drift in y)."""
    changed = True
    while changed:
        changed = False
        out: list[dict] = []
        for line in lines:
            merged = False
            for other in out:
                v_overlap = (min(line["y1"], other["y1"]) -
                             max(line["y"], other["y"]))
                if v_overlap < 0.40 * min(line["h"], other["h"]):
                    continue
                h_gap = max(0, max(line["x"], other["x"]) -
                            min(line["x1"], other["x1"]))
                if h_gap > 0.6 * max(line["h"], other["h"]):
                    continue
                x0 = min(line["x"], other["x"])
                x1 = max(line["x1"], other["x1"])
                y0 = min(line["y"], other["y"])
                y1 = max(line["y1"], other["y1"])
                if x1 - x0 > 0.95 * content_w or y1 - y0 > max_height:
                    continue
                other.update(x=x0, y=y0, x1=x1, y1=y1,
                             parts=other["parts"] + line["parts"],
                             area=other["area"] + line["area"])
                other["w"], other["h"] = x1 - x0, y1 - y0
                merged = True
                changed = True
                break
            if not merged:
                out.append(line)
        lines = out
    return lines


def separate_overlaps(lines: list[dict], ink: np.ndarray,
                      box: tuple[int, int, int, int]) -> list[dict]:
    """Split vertically overlapping line boxes at the ink valley between them."""
    x0, y0, x1, y1 = box
    prof = (ink[y0:y1, x0:x1] > 0).mean(axis=1)
    prof = cv2.GaussianBlur(prof.reshape(-1, 1), (1, 3), 0).ravel()
    lines = sorted(lines, key=lambda l: l["y"])
    for a, b in zip(lines, lines[1:]):
        lo = max(a["y"], b["y"]) - y0
        hi = min(a["y1"], b["y1"]) - y0
        if hi <= lo:
            continue
        seg = prof[lo:hi + 1]
        if len(seg) == 0:
            continue
        cut = lo + int(np.argmin(seg))
        pa = prof[max(0, a["y"] - y0):a["y1"] - y0]
        pb = prof[max(0, b["y"] - y0):b["y1"] - y0]
        peak = max(float(pa.max()) if len(pa) else 0.0,
                   float(pb.max()) if len(pb) else 0.0)
        if peak <= 0 or prof[cut] > 0.5 * peak:
            continue
        if cut <= a["y"] - y0 + 2 or cut >= b["y1"] - y0 - 2:
            continue
        a["y1"] = y0 + cut
        b["y"] = y0 + cut + 1
        a["h"] = a["y1"] - a["y"]
        b["h"] = b["y1"] - b["y"]
    return lines


def drop_contained(lines: list[dict], share: float = 0.75) -> list[dict]:
    """Drop fragments that sit inside a larger detected line."""
    kept: list[dict] = []
    for line in lines:
        area = max(1, line["w"] * line["h"])
        inside = False
        for other in kept:
            x0 = max(line["x"], other["x"])
            x1 = min(line["x1"], other["x1"])
            y0 = max(line["y"], other["y"])
            y1 = min(line["y1"], other["y1"])
            if x1 <= x0 or y1 <= y0:
                continue
            inter = (x1 - x0) * (y1 - y0)
            iou = inter / max(1.0, area + other["w"] * other["h"] - inter)
            if inter / area > share or iou > 0.35:
                inside = True
                break
        if not inside:
            kept.append(line)
    return kept


def _lines_from_response(resp: np.ndarray, p: Params
                         ) -> tuple[list[dict], tuple, np.ndarray]:
    """Run the line pipeline on one polarity of the ink response."""
    thr, _ = cv2.threshold(resp, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
    thr = max(6.0, thr * p.otsu_scale)
    ink = (resp > thr).astype(np.uint8) * 255
    ink = cv2.morphologyEx(ink, cv2.MORPH_CLOSE,
                           cv2.getStructuringElement(cv2.MORPH_RECT, (2, 2)))
    box = content_box(ink, p)
    x0, y0, x1, y1 = box
    comps = components_in_band(ink, box, p)
    lines = group_lines(comps, x1 - x0)
    lines = [refine_line(l, resp, thr, resp.shape[1]) for l in lines]

    content_w = x1 - x0
    work_h = resp.shape[0]
    kept = []
    for line in lines:
        hh, ww = line["h"], line["w"]
        if not (p.min_line_height <= hh <= p.max_line_height_frac * work_h):
            continue
        if ww < p.min_line_width_frac * content_w or ww < 3 * hh:
            continue
        if ww / max(1, hh) < p.min_aspect:
            continue
        if line["parts"] < p.min_parts:
            continue
        fill = line["area"] / max(1, ww * hh)
        if fill > p.max_fill:
            continue
        lx0, lx1 = max(x0, line["x"]), min(x1, line["x1"])
        ly0, ly1 = max(y0, line["y"]), min(y1, line["y1"])
        if lx1 - lx0 < 0.5 * ww or ly1 - ly0 < 0.5 * hh:
            continue
        line.update(x=lx0, x1=lx1, y=ly0, y1=ly1,
                    w=lx1 - lx0, h=ly1 - ly0, fill=fill)
        kept.append(line)

    kept = merge_same_baseline(kept, content_w)
    kept = merge_overlapping_rows(kept, content_w,
                                  int(p.max_line_height_frac * work_h))
    kept = separate_overlaps(kept, ink, box)
    kept.sort(key=lambda l: -(l["w"] * l["h"]))
    kept = drop_contained(kept)
    kept.sort(key=lambda l: (l["y"], l["x"]))
    return kept, box, ink


def detect_writings(bgr: np.ndarray, p: Params,
                    debug: bool = False) -> tuple[list[dict], dict]:
    h, w = bgr.shape[:2]
    # Run the detector at a fixed height so pixel thresholds behave the same
    # for a 300 px thumbnail and a 3000 px scan.  Crops still come from the
    # original image, so no detail is lost.
    sc = p.detect_height / float(h)
    if 0.75 <= sc <= 1.33:
        work = bgr
        sc = 1.0
    else:
        work = cv2.resize(bgr, None, fx=sc, fy=sc,
                          interpolation=cv2.INTER_AREA if sc < 1.0
                          else cv2.INTER_CUBIC)
    # Bright lettering (gold on leather) and dark lettering (ink on paper)
    # both occur; run both contrast directions and merge the lines.
    responses = _polarity_responses(work, p)
    kept: list[dict] = []
    boxes = []
    for resp in responses:
        lines, box, ink = _lines_from_response(resp, p)
        kept.extend(lines)
        boxes.append(box)
    kept.sort(key=lambda l: -(l["w"] * l["h"]))
    kept = drop_contained(kept, share=0.45)
    kept.sort(key=lambda l: (l["y"], l["x"]))

    info = dict(content_box=boxes[0] if boxes else (0, 0, w, h),
                lines=len(kept), scale=sc)
    if sc != 1.0:
        for line in kept:
            for key in ("x", "y", "x1", "y1", "w", "h"):
                line[key] = line[key] / sc
        info["content_box"] = tuple(v / sc for v in info["content_box"])
    kept = [l for l in kept if l["w"] >= 4 and l["h"] >= 4]
    return kept, info


def crop_line(bgr: np.ndarray, line: dict, p: Params,
              prev_line: dict | None = None,
              next_line: dict | None = None) -> tuple[np.ndarray, tuple]:
    """Crop one line, keeping padding inside the gap to its neighbours."""
    h, w = bgr.shape[:2]
    pad_x = max(4, int(round(p.pad_x * line["h"])))
    pad_y = max(2, int(round(p.pad_y * line["h"])))
    gap_top = line["y"] - (prev_line["y1"] if prev_line else 0)
    gap_bottom = (next_line["y"] if next_line else h) - line["y1"]
    pad_top = min(pad_y, max(0, int(gap_top) // 2))
    pad_bottom = min(pad_y, max(0, int(gap_bottom) // 2))
    x0 = int(max(0, line["x"] - pad_x))
    x1 = int(min(w, line["x1"] + pad_x))
    y0 = int(max(0, line["y"] - pad_top))
    y1 = int(min(h, line["y1"] + pad_bottom))
    return bgr[y0:y1, x0:x1], (x0, y0, x1, y1)


# ---------------------------------------------------------------------------
# Output
# ---------------------------------------------------------------------------

def contact_sheet(images: list[np.ndarray], gap: int = 12) -> np.ndarray:
    if not images:
        return np.zeros((1, 1, 3), np.uint8)
    width = max(im.shape[1] for im in images)
    height = sum(im.shape[0] for im in images) + gap * (len(images) + 1)
    sheet = np.full((height, width + 2 * gap, 3), 22, np.uint8)
    y = gap
    for im in images:
        x = (sheet.shape[1] - im.shape[1]) // 2
        sheet[y:y + im.shape[0], x:x + im.shape[1]] = im
        y += im.shape[0] + gap
    return sheet


def annotate(bgr: np.ndarray, lines: list[dict]) -> np.ndarray:
    out = bgr.copy()
    for i, line in enumerate(lines, start=1):
        x0, y0 = int(line["x"]), int(line["y"])
        x1, y1 = int(line["x1"]), int(line["y1"])
        cv2.rectangle(out, (x0, y0), (x1, y1), (0, 255, 0), 1)
        cv2.putText(out, str(i), (x0, max(10, y0 - 3)),
                    cv2.FONT_HERSHEY_SIMPLEX, 0.45, (0, 255, 0), 1,
                    cv2.LINE_AA)
    return out


# ---------------------------------------------------------------------------
# CLI
# ---------------------------------------------------------------------------

def load_cover(path: Path, p: Params, from_photo: bool
               ) -> np.ndarray | None:
    bgr = cv2.imread(str(path), cv2.IMREAD_COLOR)
    if bgr is None:
        return None
    if not from_photo:
        return bgr
    if detect_covers is None:
        print("error: --from-photo needs detect_book_covers.py next to this "
              "script", file=sys.stderr)
        return None
    covers = detect_covers(bgr, CoverParams(top=1))
    if not covers:
        print("error: no cover found in the photo", file=sys.stderr)
        return None
    return warp_cover(bgr, covers[0]["quad"])


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(
        description="Detect the written lines on a book cover and upscale "
                    "them.")
    ap.add_argument("image", type=Path)
    ap.add_argument("-o", "--out", type=Path, default=Path("writings"))
    ap.add_argument("--from-photo", action="store_true",
                    help="run cover detection on a full photo first")
    ap.add_argument("--scale", type=int, default=4, help="upscale factor")
    ap.add_argument("--classical", action="store_true",
                    help="skip the neural upscaler and use Lanczos+CLAHE")
    ap.add_argument("--sr-model", type=Path, default=None,
                    help="path to a Real-ESRGAN ONNX model")
    ap.add_argument("--min-height", type=int, default=7)
    ap.add_argument("--debug", action="store_true",
                    help="write the ink mask and annotated cover")
    args = ap.parse_args(argv)

    default_model = Path(__file__).with_name("models") / \
        "realesr-general-x4v3.onnx"
    sr_model = None
    if not args.classical:
        sr_model = args.sr_model or (default_model
                                     if default_model.exists() else None)

    p = Params(scale=max(1, args.scale), sr_model=sr_model,
               min_line_height=args.min_height)
    cover = load_cover(args.image, p, args.from_photo)
    if cover is None:
        print(f"error: cannot use {args.image}", file=sys.stderr)
        return 1

    lines, info = detect_writings(cover, p, debug=args.debug)
    if not lines:
        print("no writings found", file=sys.stderr)
        return 2

    up = Upscaler(p)
    args.out.mkdir(parents=True, exist_ok=True)
    payload = {"image": str(args.image), "writings": [],
               "content_box": [int(v) for v in info["content_box"]],
               "upscaler": "real-esrgan" if up.net is not None else
               "lanczos+clahe"}
    crops = []
    placements = []
    for i, line in enumerate(lines, start=1):
        crop, box = crop_line(cover, line, p,
                              prev_line=lines[i - 2] if i > 1 else None,
                              next_line=lines[i] if i < len(lines) else None)
        if crop.size == 0 or crop.shape[0] < 2 or crop.shape[1] < 2:
            continue
        big = up(crop)
        big = sharpen_lightly(big)
        name = f"writing_{i:02d}.png"
        cv2.imwrite(str(args.out / name), big)
        crops.append(big)
        placements.append((box, big))
        payload["writings"].append({
            "file": name,
            "box": [int(v) for v in box],
            "height": int(line["h"]),
            "aspect": float(round(line["w"] / max(1, line["h"]), 2)),
            "parts": int(line["parts"]),
            "fill": float(round(line.get("fill", 0.0), 3)),
            "output_size": [int(big.shape[1]), int(big.shape[0])],
        })
        print(f"writing {i}: box={tuple(int(v) for v in box)} "
              f"h={line['h']} aspect={line['w'] / max(1, line['h']):.1f} "
              f"-> {args.out / name} ({big.shape[1]}x{big.shape[0]})")

    if crops:
        cv2.imwrite(str(args.out / "writings_sheet.jpg"),
                    contact_sheet(crops))
    cv2.imwrite(str(args.out / "writings_debug.jpg"), annotate(cover, lines))
    enhanced = compose_enhanced_cover(cover, up, placements, p.scale)
    cv2.imwrite(str(args.out / "cover_enhanced.jpg"), enhanced,
                [cv2.IMWRITE_JPEG_QUALITY, 95])
    payload["enhanced_cover"] = {
        "file": "cover_enhanced.jpg",
        "size": [int(enhanced.shape[1]), int(enhanced.shape[0])],
    }

    if args.debug:
        cv2.imwrite(str(args.out / "debug_ink.png"), ink_mask(cover, p))

    (args.out / "writings.json").write_text(
        json.dumps(payload, indent=2, ensure_ascii=False))
    print(f"{len(lines)} line(s), upscaler="
          f"{payload['upscaler']}, box={info['content_box']}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
