#!/usr/bin/env python3
"""
Detect Islamic book covers in a photo and save straightened crops.

The reference case is a bookstore photo: a large dark green cover with an
ornate gold border, next to a second book seen at an angle, standing on a
white shelf with a blurred bookshelf behind.  A plain Canny + findContours
pass fails on that image for three reasons:

  * the two books touch, so their silhouettes merge into one contour;
  * the ornate gold border produces many inner rectangles that compete with
    the real outer edge;
  * the Telegram watermark covers the bottom-right corner of the cover.

The pipeline below handles all three:

  1. GrabCut segments the book bodies from the background (colour and focus
     differences are strong), giving one region per book.
  2. Wide regions are split at the deepest vertical valley, so books standing
     side by side become separate regions.
  3. For every region a quadrilateral is fitted: start from the minimum-area
     rectangle and then re-fit each side independently with RANSAC on the
     silhouette, choosing among the hypotheses by how well the side is
     supported by real image gradients.  The gradient test is what keeps the
     true cover edge (a long, clean step against the shelf) instead of the
     watermark's horizontal text line, and what recovers the visually
     occluded bottom-right corner by extending the visible bottom edge.
  4. Every candidate is scored for cover-likeness (area, aspect, right angles,
     silhouette precision/recall, edge and line support, interior background
     share, gold ornament ratio, sharpness, contrast) and non-overlapping
     ones are kept.

Usage:
    python3 detect_book_covers.py test.jpg -o out
    python3 detect_book_covers.py test.jpg -o out --top 1 --debug
    python3 detect_book_covers.py photo.jpg -o out --min-score 0.4

Exit codes: 0 = covers found, 1 = unreadable image, 2 = no covers found.

Outputs (in the -o directory):
    annotated.jpg   input with the detected covers outlined and numbered
    cover_01.jpg    perspective-corrected crop, best cover first
    covers.json     polygons, scores and per-candidate metrics

Requires: opencv-python(-headless), numpy
"""

from __future__ import annotations

import argparse
import json
import math
import sys
from dataclasses import dataclass, field
from pathlib import Path

import cv2
import numpy as np


# ---------------------------------------------------------------------------
# Configuration
# ---------------------------------------------------------------------------

@dataclass
class Params:
    """Tunable knobs and scoring weights."""

    work_size: int = 1100            # longest side used while detecting
    edge_margin: float = 0.02        # image border ignored by GrabCut
    grabcut_iters: int = 5

    min_area_frac: float = 0.020     # ignore anything smaller than this
    max_area_frac: float = 0.88      # and anything filling most of the frame
    min_region_frac: float = 0.012   # smallest segmented blob worth fitting
    min_aspect: float = 0.45         # width / height of a front cover
    max_aspect: float = 1.90         # (spines are narrower and are skipped)
    min_fill: float = 0.80           # quad vs. its min-area rectangle
    min_edge_support: float = 0.50   # share of perimeter on strong gradients
    min_line_support: float = 0.68   # gradient support per fitted side
    max_corner_cos: float = 0.45     # mean |cos| of the four corner angles
    max_interior_bg: float = 0.16    # share of background-like pixels inside
    iou_suppress: float = 0.30       # drop overlapping detections above this
    top: int = 0                     # keep at most N covers (0 = all)
    min_score: float = 0.50          # drop low-confidence detections
    require_gold: bool = False       # only keep covers with gold work

    weights: dict = field(default_factory=lambda: {
        "line": 0.24,       # per-side gradient support
        "edge": 0.16,       # perimeter on edges
        "area": 0.12,
        "coverage": 0.10,
        "aspect": 0.14,
        "angle": 0.08,
        "contrast": 0.02,
        "gold": 0.06,
        "sharpness": 0.08,
    })
    gold_weight: float | None = None

    def __post_init__(self) -> None:
        if self.gold_weight is not None:
            self.weights = dict(self.weights)
            self.weights["gold"] = self.gold_weight


# ---------------------------------------------------------------------------
# Geometry helpers
# ---------------------------------------------------------------------------

def order_quad(pts: np.ndarray) -> np.ndarray:
    """Order 4 points as top-left, top-right, bottom-right, bottom-left."""
    pts = np.asarray(pts, np.float32).reshape(4, 2)
    s = pts.sum(axis=1)
    d = np.diff(pts, axis=1).ravel()  # y - x
    return np.array([
        pts[np.argmin(s)],   # TL
        pts[np.argmin(d)],   # TR
        pts[np.argmax(s)],   # BR
        pts[np.argmax(d)],   # BL
    ], np.float32)


def quad_area(q: np.ndarray) -> float:
    return float(abs(cv2.contourArea(np.asarray(q, np.float32))))


def side_data(q: np.ndarray, k: int) -> tuple[np.ndarray, np.ndarray, float]:
    """Start point, unit direction and length of side k."""
    a, b = np.asarray(q[k], np.float64), np.asarray(q[(k + 1) % 4], np.float64)
    d = b - a
    L = float(np.linalg.norm(d))
    return a, d / (L + 1e-9), L


def line_intersect(pa: np.ndarray, da: np.ndarray,
                   pb: np.ndarray, db: np.ndarray) -> np.ndarray | None:
    A = np.array([[da[0], -db[0]], [da[1], -db[1]]])
    if abs(np.linalg.det(A)) < 1e-6:
        return None
    t, _ = np.linalg.solve(A, pb - pa)
    return pa + t * da


def quad_iou(a: np.ndarray, b: np.ndarray) -> float:
    inter, _ = cv2.intersectConvexConvex(
        np.asarray(a, np.float32), np.asarray(b, np.float32))
    if inter <= 0:
        return 0.0
    union = quad_area(a) + quad_area(b) - inter
    return float(inter / union) if union > 0 else 0.0


def polygon_mask(shape: tuple[int, int], q: np.ndarray,
                 grow: int = 0) -> np.ndarray:
    mask = np.zeros(shape[:2], np.uint8)
    pts = np.round(np.asarray(q)).astype(np.int32)
    if grow:
        c = pts.mean(axis=0)
        v = pts - c
        n = np.linalg.norm(v, axis=1, keepdims=True) + 1e-6
        pts = (pts + grow * v / n).astype(np.int32)
    cv2.fillConvexPoly(mask, pts, 255)
    return mask


def side_lengths(q: np.ndarray) -> tuple[float, float]:
    q = order_quad(q)
    w = 0.5 * (np.linalg.norm(q[1] - q[0]) + np.linalg.norm(q[2] - q[3]))
    h = 0.5 * (np.linalg.norm(q[3] - q[0]) + np.linalg.norm(q[2] - q[1]))
    return float(w), float(h)


def corner_cos(q: np.ndarray) -> float:
    """Mean |cos(interior angle)|; 0 for perfect right angles."""
    q = order_quad(q)
    vals = []
    for i in range(4):
        v1 = q[(i - 1) % 4] - q[i]
        v2 = q[(i + 1) % 4] - q[i]
        c = np.dot(v1, v2) / (np.linalg.norm(v1) * np.linalg.norm(v2) + 1e-9)
        vals.append(abs(float(c)))
    return float(np.mean(vals))


# ---------------------------------------------------------------------------
# Image evidence (gradients, colours) + quad fitting
# ---------------------------------------------------------------------------

class Evidence:
    """Per-image structures needed by the fitter and the scorer."""

    def __init__(self, bgr: np.ndarray):
        self.bgr = bgr
        self.h, self.w = bgr.shape[:2]
        gray = cv2.cvtColor(bgr, cv2.COLOR_BGR2GRAY)
        self.gray = gray
        smooth = cv2.GaussianBlur(gray.astype(np.float32), (5, 5), 0)
        gx = cv2.Sobel(smooth, cv2.CV_32F, 1, 0, ksize=3)
        gy = cv2.Sobel(smooth, cv2.CV_32F, 0, 1, ksize=3)
        self.gmag = np.hypot(gx, gy)
        self.gdir = np.arctan2(gy, gx)
        self.hsv = cv2.cvtColor(bgr, cv2.COLOR_BGR2HSV)
        self.S = self.hsv[:, :, 1]
        self.V = self.hsv[:, :, 2]
        # "bright, unsaturated" = typical background of a product/shelf photo
        self.bg_like = (self.V > 175) & (self.S < 55)
        # stricter version used to spot the bright gap between two books
        self.seam_bg = (self.V > 190) & (self.S < 40)

    # -- gradient support of a line, sampled along its length --------------
    def line_support(self, p: np.ndarray, d: np.ndarray, length: float,
                     samples: int = 120) -> tuple[float, float]:
        t = np.linspace(0.02, 0.98, samples) * length
        xs = p[0] + t * d[0]
        ys = p[1] + t * d[1]
        nx, ny = -d[1], d[0]
        normal_angle = math.atan2(ny, nx)
        best = np.zeros(samples)
        for off in (-2.5, -1.5, -0.5, 0.5, 1.5, 2.5):
            xi = np.clip(np.round(xs + off * nx).astype(int), 0, self.w - 1)
            yi = np.clip(np.round(ys + off * ny).astype(int), 0, self.h - 1)
            m = self.gmag[yi, xi]
            aligned = np.abs(np.cos(self.gdir[yi, xi] - normal_angle)) > 0.55
            best = np.maximum(best, m * aligned)
        return float((best > 70).mean()), float(best.mean())

    def seg_support(self, a: np.ndarray, b: np.ndarray, thr: float = 35.0,
                    tol: float = 2.5) -> float:
        """Share of segment a->b lying on an edge of the right direction."""
        a = np.asarray(a, np.float64)
        b = np.asarray(b, np.float64)
        v = b - a
        L = float(np.linalg.norm(v))
        if L < 6:
            return 0.0
        u = v / L
        n = np.array([-u[1], u[0]])
        ang = math.atan2(n[1], n[0])
        t = np.linspace(0.03, 0.97, 64)
        pts = a[None, :] + t[:, None] * v[None, :]
        best = np.zeros(len(t))
        for o in (-tol, 0.0, tol):
            xi = np.clip(np.round(pts[:, 0] + o * n[0]).astype(int),
                         0, self.w - 1)
            yi = np.clip(np.round(pts[:, 1] + o * n[1]).astype(int),
                         0, self.h - 1)
            g = self.gmag[yi, xi] * (
                np.abs(np.cos(self.gdir[yi, xi] - ang)) > 0.6)
            best = np.maximum(best, g)
        return float((best > thr).mean())

    def quad_support(self, q: np.ndarray) -> float:
        """Mean per-side gradient support."""
        vals = []
        for k in range(4):
            p, d, L = side_data(q, k)
            vals.append(self.line_support(p, d, L)[0])
        return float(np.mean(vals))

    # -- background share inside the object, per side and overall ----------
    def interior_bg(self, q: np.ndarray) -> float:
        m = polygon_mask((self.h, self.w), q)
        er = cv2.erode(m, np.ones((9, 9), np.uint8))
        if er.sum() == 0:
            return 0.0
        return float(self.bg_like[er > 0].mean())

    def gold_ratio(self, q: np.ndarray) -> float:
        m = polygon_mask((self.h, self.w), q)
        gold = cv2.inRange(self.hsv, np.array([14, 90, 80]),
                           np.array([40, 255, 255]))
        inside = gold[m > 0]
        return float(inside.mean() / 255.0) if inside.size else 0.0

    def sharpness(self, q: np.ndarray) -> float:
        x, y, bw, bh = cv2.boundingRect(np.asarray(q, np.int32))
        x0, y0 = max(0, x), max(0, y)
        x1, y1 = min(self.w, x + bw), min(self.h, y + bh)
        if x1 - x0 < 8 or y1 - y0 < 8:
            return 0.0
        lap = cv2.Laplacian(self.gray[y0:y1, x0:x1], cv2.CV_32F)
        return min(1.0, math.log1p(float(lap.var())) / math.log1p(6000.0))

    def interior_seam(self, q: np.ndarray) -> float:
        """Length of a narrow bright strip running through the quad, 0..1.

        Two books standing side by side leave a thin gap of background between
        them.  If a quad swallows both books, that gap runs vertically through
        the interior.  The check is per row (the gap is only a few pixels
        wide) and only counts narrow bright runs well inside the quad.
        """
        inside = polygon_mask((self.h, self.w), q) > 0
        x, y, bw, bh = cv2.boundingRect(np.asarray(q, np.int32))
        x0, y0 = max(0, x), max(0, y)
        x1, y1 = min(self.w, x + bw), min(self.h, y + bh)
        if x1 - x0 < 20 or y1 - y0 < 40:
            return 0.0
        inside = inside[y0:y1, x0:x1]
        bright = self.seam_bg[y0:y1, x0:x1]
        width = x1 - x0
        max_run = max(3, int(0.05 * width))
        rows = []
        for yy in range(0, y1 - y0):
            row = np.nonzero(inside[yy])[0]
            if len(row) < 10:
                rows.append(False)
                continue
            seg = bright[yy, row]
            found = False
            i = 0
            n = len(seg)
            while i < n:
                if seg[i]:
                    j = i
                    while j < n and seg[j]:
                        j += 1
                    pos = (row[i] + row[j - 1]) / 2.0 / max(1, width)
                    if 0.15 < pos < 0.92 and (j - i) <= max_run:
                        found = True
                    i = j
                else:
                    i += 1
            rows.append(found)
        # longest contiguous stretch of rows with such a strip
        best = cur = 0
        for flag in rows:
            cur = cur + 1 if flag else 0
            best = max(best, cur)
        return best / max(1, len(rows))

    def contrast(self, q: np.ndarray) -> float:
        m_in = polygon_mask((self.h, self.w), q)
        m_out = polygon_mask((self.h, self.w), q, grow=8)
        inner = self.gray[m_in > 0]
        ring = self.gray[(m_out > 0) & (m_in == 0)]
        if inner.size == 0 or ring.size == 0:
            return 0.0
        return abs(float(inner.mean()) - float(ring.mean())) / 255.0


class QuadFitter:
    """Fit a quadrilateral to one segmented region.

    Each side independently re-fits a line to the silhouette points near the
    current side.  Candidate lines come from RANSAC; they are ranked by
    (a) gradient support in the image, so the side lands on a real edge and not
    on a mask artefact, and (b) the share of the strip just inside the line
    that looks like background, which rejects lines that would include shelf
    space (e.g. a watermark's horizontal text row) in the quad.
    """

    def __init__(self, ev: Evidence, rng: np.random.Generator):
        self.ev = ev
        self.rng = rng

    def fit(self, region: np.ndarray, iterations: int = 4,
            verbose: bool = False) -> np.ndarray | None:
        cnts, _ = cv2.findContours(region, cv2.RETR_EXTERNAL,
                                   cv2.CHAIN_APPROX_NONE)
        if not cnts:
            return None
        cnt = max(cnts, key=cv2.contourArea)
        pts = cnt.reshape(-1, 2).astype(np.float64)
        quad = order_quad(cv2.boxPoints(cv2.minAreaRect(cnt)))

        for it in range(iterations):
            sides = []
            for k in range(4):
                p, d, L = side_data(quad, k)
                n = np.array([-d[1], d[0]])
                rel = pts - p
                perp = rel @ n
                along = rel @ d
                band = max(10.0, 0.20 * L)
                sel = (np.abs(perp) < band) & (along > 0.02 * L) & \
                      (along < 0.98 * L)
                hypotheses = [dict(p=p, d=d, inliers=0)]
                hypotheses += self._ransac(pts[sel], L)

                best = None
                for hyp in hypotheses:
                    hp, hd = hyp["p"], hyp["d"]
                    dist = abs(float((hp - p) @ n))
                    ang = math.degrees(math.acos(min(
                        1.0, abs(float(hd @ d)))))
                    if ang > 22 or dist > 0.22 * L:
                        continue
                    sup, mean_grad = self.ev.line_support(hp, hd, L)
                    if mean_grad < 40:
                        continue
                    inlier_term = min(1.0, hyp["inliers"] / max(1.0, 0.55 * L))
                    # ghost quad: look at the strip just inside this side
                    ghost = self._side_ghost(quad, k, hp, hd, L)
                    score = sup * (0.75 + 0.25 * inlier_term) * \
                        (1.0 - 0.85 * ghost)
                    if verbose:
                        print(f"  it{it} side{k}: sup={sup:.2f} "
                              f"grad={mean_grad:.0f} inl={hyp['inliers']} "
                              f"ghost={ghost:.2f} score={score:.2f}")
                    if best is None or score > best[0]:
                        best = (score, hp, hd)
                sides.append(best)

            corners = []
            for k in range(4):
                prev = sides[(k - 1) % 4]
                cur = sides[k]
                if prev is None or cur is None:
                    corners = None
                    break
                c = line_intersect(prev[1], prev[2], cur[1], cur[2])
                if c is None:
                    corners = None
                    break
                corners.append(c)
            if corners is None:
                break
            new_quad = np.array(corners, np.float32)
            if np.abs(new_quad - quad).max() < 0.5:
                quad = new_quad
                break
            quad = new_quad
        return order_quad(quad)

    def _side_ghost(self, quad: np.ndarray, k: int, p: np.ndarray,
                    d: np.ndarray, L: float) -> float:
        """Background share of the strip just inside a candidate side line."""
        q = order_quad(quad)
        # orient the candidate line the same way as the current side
        _, cd, _ = side_data(q, k)
        if float(d @ cd) < 0:
            d, p = -d, p
        n = np.array([-d[1], d[0]])  # interior side for a clockwise quad
        t = np.linspace(0.05, 0.95, 90) * L
        vals = []
        for off in (4.0, 7.0, 10.0):
            xi = np.clip(np.round(p[0] + t * d[0] + off * n[0]).astype(int),
                         0, self.ev.w - 1)
            yi = np.clip(np.round(p[1] + t * d[1] + off * n[1]).astype(int),
                         0, self.ev.h - 1)
            vals.append(self.ev.bg_like[yi, xi])
        return float(np.mean(vals))

    def _ransac(self, pts: np.ndarray, span: float, iters: int = 400,
                thresh: float = 1.8, keep: int = 6) -> list[dict]:
        pts = np.asarray(pts, np.float64)
        n = len(pts)
        if n < 10:
            return []
        clusters: list[dict] = []
        for _ in range(iters):
            i, j = self.rng.integers(0, n, 2)
            if i == j:
                continue
            p, q = pts[i], pts[j]
            v = q - p
            L = float(np.linalg.norm(v))
            if L < 0.25 * span:
                continue
            d = v / L
            nrm = np.array([-d[1], d[0]])
            inl = np.abs((pts - p) @ nrm) < thresh
            count = int(inl.sum())
            if count < 10:
                continue
            ang = math.atan2(d[1], d[0]) % math.pi
            rho = float(p @ nrm)
            merged = False
            for cl in clusters:
                da = abs(((ang - cl["ang"] + math.pi / 2) % math.pi)
                         - math.pi / 2)
                if da < math.radians(3) and abs(rho - cl["rho"]) < 6:
                    merged = True
                    if count > cl["count"]:
                        cl.update(count=count, ang=ang, rho=rho, p=p, d=d,
                                  inl=inl)
                    break
            if not merged:
                clusters.append(dict(count=count, ang=ang, rho=rho, p=p, d=d,
                                     inl=inl))
        clusters.sort(key=lambda c: -c["count"])
        out = []
        for cl in clusters[:keep]:
            vx, vy, x0, y0 = cv2.fitLine(
                pts[cl["inl"]].astype(np.float32), cv2.DIST_L2, 0, 0.01,
                0.01).ravel()
            d = np.array([vx, vy], np.float64)
            if float(d @ cl["d"]) < 0:
                d = -d
            out.append(dict(p=np.array([x0, y0]), d=d, inliers=cl["count"]))
        return out


# ---------------------------------------------------------------------------
# Region proposals
# ---------------------------------------------------------------------------

def foreground_mask(bgr: np.ndarray, p: Params,
                    center_seed: bool = False) -> np.ndarray:
    """GrabCut foreground mask.

    Two seeds are useful.  The rectangle seed (default) works for dark covers
    on light backgrounds: the foreground model sees the whole cover including
    its differently coloured panels.  The compact centre seed keeps light
    covers from dissolving into a light background, at the cost of splitting
    the cover when its panels differ strongly in colour; a closing pass
    reconnects the pieces.
    """
    h, w = bgr.shape[:2]
    mx = int(round(w * p.edge_margin))
    my = int(round(h * p.edge_margin))
    mx = max(mx, 3)
    my = max(my, 3)
    mask = np.full((h, w), cv2.GC_PR_BGD, np.uint8)
    mask[:my, :] = cv2.GC_BGD
    mask[h - my:, :] = cv2.GC_BGD
    mask[:, :mx] = cv2.GC_BGD
    mask[:, w - mx:] = cv2.GC_BGD
    bgd = np.zeros((1, 65), np.float64)
    fgd = np.zeros((1, 65), np.float64)
    cv2.setRNGSeed(0)
    if center_seed:
        sx0, sx1 = int(w * 0.28), int(w * 0.72)
        sy0, sy1 = int(h * 0.22), int(h * 0.78)
        mask[sy0:sy1, sx0:sx1] = cv2.GC_PR_FGD
        cv2.grabCut(bgr, mask, None, bgd, fgd, p.grabcut_iters,
                    cv2.GC_INIT_WITH_MASK)
    else:
        rect = (mx, my, w - 2 * mx - 1, h - 2 * my - 1)
        mask[:] = cv2.GC_BGD
        cv2.grabCut(bgr, mask, rect, bgd, fgd, p.grabcut_iters,
                    cv2.GC_INIT_WITH_RECT)
    m = ((mask == cv2.GC_FGD) | (mask == cv2.GC_PR_FGD)).astype(np.uint8)
    k = 15 if center_seed else 5
    m = cv2.morphologyEx(m, cv2.MORPH_CLOSE,
                         cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (k, k)))
    return m


def drop_border_background(mask: np.ndarray, ev: Evidence) -> np.ndarray:
    """Remove bright, unsaturated background connected to the image border.

    GrabCut occasionally leaks into the shelf or table below a book (and into
    watermarks lying on it).  Those areas are background coloured and reach
    the image border, so a border-connected flood over background-like pixels
    removes them without touching the cover itself.
    """
    bg = ev.bg_like.astype(np.uint8)
    n, lab, stats, _ = cv2.connectedComponentsWithStats(bg)
    if n <= 1:
        return mask
    border = np.concatenate([lab[0, :], lab[-1, :], lab[:, 0], lab[:, -1]])
    border_labels = np.unique(border)
    border_labels = border_labels[border_labels != 0]
    if border_labels.size == 0:
        return mask
    reachable = np.isin(lab, border_labels)
    out = mask.copy()
    out[reachable] = 0
    # do not eat the subject: a light cover is background-coloured too and is
    # connected to the (light) background
    if out.sum() < 0.5 * mask.sum():
        return mask
    return out


def cut_background_seams(region: np.ndarray, ev: Evidence) -> np.ndarray:
    """Zero out narrow vertical runs of background colour inside a region.

    GrabCut sometimes bridges the bright gap between two books standing side
    by side, welding them into one blob.  The gap is background coloured
    (bright, unsaturated), so it can be found column by column and cut.
    """
    ys, xs = np.nonzero(region)
    if len(xs) == 0:
        return region
    x0, x1 = xs.min(), xs.max()
    y0, y1 = ys.min(), ys.max()
    if x1 - x0 < 24:
        return region
    on = region[y0:y1 + 1, x0:x1 + 1] > 0
    bg = ev.bg_like[y0:y1 + 1, x0:x1 + 1] & on
    rows = on.sum(axis=0)
    cols = bg.sum(axis=0)
    frac = np.divide(cols, rows, out=np.zeros_like(cols, dtype=float),
                     where=rows > 0)
    strong = frac > 0.42
    if not strong.any():
        return region
    out = region.copy()
    run_start = None
    cut = False
    for i, s in enumerate(np.append(strong, False)):
        if s and run_start is None:
            run_start = i
        elif not s and run_start is not None:
            if i - run_start >= 2:
                out[y0:y1 + 1, x0 + run_start:x0 + i] = 0
                cut = True
            run_start = None
    return out if cut else region


def split_region(region: np.ndarray, min_area: float,
                 gray: np.ndarray | None = None,
                 max_parts: int = 8) -> list[np.ndarray]:
    """Separate touching books at vertical valleys, outline steps or seams."""
    parts: list[np.ndarray] = []
    queue = [region]
    while queue and len(parts) < max_parts:
        reg = queue.pop(0)
        ys, xs = np.nonzero(reg)
        if len(xs) == 0:
            continue
        x0, x1 = xs.min(), xs.max()
        y0, y1 = ys.min(), ys.max()
        width, height = x1 - x0 + 1, y1 - y0 + 1

        if width < 0.35 * height or width < 40:
            parts.append(reg)
            continue
        sub = reg[y0:y1 + 1, x0:x1 + 1]
        occ = sub.sum(axis=0).astype(np.float64)
        if occ.max() <= 0:
            parts.append(reg)
            continue
        lo, hi = int(width * 0.15), int(width * 0.90)
        if hi <= lo:
            parts.append(reg)
            continue
        occ_n = occ / max(1.0, occ.max())

        def cover_like_parts(sx: int) -> bool:
            if sx <= 2 or sx >= width - 3:
                return False
            lw, rw = sx, width - sx
            return max(lw, rw) / float(height) >= 0.45 and \
                min(lw, rw) >= 0.03 * width

        split_x = None
        # 1) a gap in the foreground mask
        if occ_n[lo:hi].min() <= 0.75:
            cand = lo + int(np.argmin(occ_n[lo:hi]))
            if cover_like_parts(cand):
                split_x = cand
        # 2) a step in the top/bottom outline (book standing behind/beside)
        if split_x is None and width >= 0.5 * height:
            on = sub > 0
            colsum = on.sum(axis=0)
            valid = colsum > max(3, 0.04 * height)
            top = np.full(width, -1, np.float64)
            bot = np.full(width, -1, np.float64)
            for cx in np.nonzero(valid)[0]:
                rows = np.nonzero(on[:, cx])[0]
                top[cx] = rows.min()
                bot[cx] = rows.max()
            w = max(5, int(0.035 * width))
            best_step = 0.0
            best_x = None
            for cx in range(int(0.25 * width), int(0.93 * width)):
                if cx - w < 0 or cx + w > width:
                    continue
                if not (valid[cx - w:cx + w]).all():
                    continue
                ts = abs(np.median(top[cx:cx + w]) - np.median(top[cx - w:cx]))
                # a shorter neighbour lifts the bottom outline on the right;
                # something hanging below the cover would lower it
                bs = np.median(bot[cx - w:cx]) - np.median(bot[cx:cx + w])
                step = max(ts, 0.6 * max(0.0, bs))
                if step > best_step and cover_like_parts(cx):
                    best_step = step
                    best_x = cx
            if best_x is not None and best_step >= max(12.0, 0.03 * height):
                split_x = best_x
        # 3) a dark seam between touching spines
        if split_x is None:
            if gray is None or width < 1.35 * height:
                parts.append(reg)
                continue
            band = gray[y0:y1 + 1, x0:x1 + 1].astype(np.float64)
            on = sub > 0
            lum = np.where(on, band, 0).sum(axis=0) / np.maximum(
                1, on.sum(axis=0))
            lum = cv2.GaussianBlur(lum.reshape(-1, 1), (1, 9), 0).ravel()
            span = max(1e-6, float(lum.max() - lum.min()))
            lum_n = (lum - lum.min()) / span
            cand = lo + int(np.argmin(lum_n[lo:hi]))
            if lum_n[cand] > 0.45 or not cover_like_parts(cand):
                parts.append(reg)
                continue
            split_x = cand
        valley_x = split_x

        found = []
        for a, b in ((0, x0 + valley_x), (x0 + valley_x, x1 + 1)):
            band = np.zeros_like(reg)
            band[:, a:b] = reg[:, a:b]
            n, lab, stats, _ = cv2.connectedComponentsWithStats(band)
            if n <= 1:
                continue
            best = 1 + int(np.argmax(stats[1:, cv2.CC_STAT_AREA]))
            if stats[best, cv2.CC_STAT_AREA] < min_area:
                continue
            found.append((lab == best).astype(np.uint8))
        if len(found) < 2:
            parts.append(reg)
        else:
            queue.extend(found)
    parts.extend(queue)
    return parts


def region_candidates(ev: Evidence, p: Params,
                      verbose: bool = False) -> list[dict]:
    h, w = ev.h, ev.w
    out = []
    fitter = QuadFitter(ev, np.random.default_rng(7))
    min_region = p.min_region_frac * w * h
    for center_seed in (False, True):
        mask = foreground_mask(ev.bgr, p, center_seed=center_seed)
        mask = drop_border_background(mask, ev)
        if mask.any() and float(ev.bg_like[mask > 0].mean()) < 0.4:
            mask = cut_background_seams(mask, ev)
        n, lab, stats, _ = cv2.connectedComponentsWithStats(mask)
        for i in range(1, n):
            if stats[i, cv2.CC_STAT_AREA] < min_region:
                continue
            region = (lab == i).astype(np.uint8)
            for part in split_region(region, min_region, gray=ev.gray):
                area = float((part > 0).sum())
                if area < min_region:
                    continue
                quad = fitter.fit(part, verbose=verbose)
                if quad is None:
                    continue
                out.append({"quad": quad, "region_mask": part,
                            "source": "region"})
    return out


def contour_candidates(ev: Evidence, p: Params) -> list[dict]:
    """Fallback: quadrilaterals found as contours of an edge map.

    Useful when GrabCut finds nothing (very busy background, unusual framing).
    """
    h, w = ev.h, ev.w
    gray = ev.gray
    clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
    L = clahe.apply(gray)
    L = cv2.bilateralFilter(L, 7, 45, 45)
    med = float(np.median(L))
    edge = cv2.Canny(L, int(max(0, 0.66 * med)),
                     int(min(255, 1.33 * med)), apertureSize=3,
                     L2gradient=True)
    edge = cv2.dilate(edge, np.ones((3, 3), np.uint8), iterations=1)
    min_area = p.min_area_frac * w * h
    contours, _ = cv2.findContours(edge, cv2.RETR_LIST,
                                   cv2.CHAIN_APPROX_SIMPLE)
    out = []
    for cnt in contours:
        area = cv2.contourArea(cnt)
        if area < 0.6 * min_area:
            continue
        hull = cv2.convexHull(cnt)
        hull_area = cv2.contourArea(hull)
        if hull_area <= 0:
            continue
        peri = cv2.arcLength(hull, True)
        quad = None
        for eps in np.linspace(0.008, 0.09, 17):
            approx = cv2.approxPolyDP(hull, eps * peri, True)
            if len(approx) == 4:
                quad = approx.reshape(4, 2).astype(np.float32)
                break
            if len(approx) < 4:
                break
        if quad is None:
            rect = cv2.minAreaRect(cnt)
            if min(rect[1]) < 12:
                continue
            quad = cv2.boxPoints(rect).astype(np.float32)
        pts = cnt.reshape(-1, 2)
        inside = polygon_mask((h, w), quad)
        in_frac = float(inside[pts[:, 1], pts[:, 0]].mean() / 255.0)
        if in_frac < 0.93:
            continue
        region = np.zeros((h, w), np.uint8)
        cv2.drawContours(region, [cnt], -1, 1, -1)
        out.append({"quad": order_quad(quad), "region_mask": region,
                    "source": "contour"})
    return out


# ---------------------------------------------------------------------------
# Scoring
# ---------------------------------------------------------------------------

def measure(ev: Evidence, cand: dict, p: Params) -> dict | None:
    q = order_quad(cand["quad"])
    if not np.all(np.isfinite(q)):
        return None
    area = quad_area(q)
    area_frac = area / (ev.w * ev.h)
    if not (p.min_area_frac <= area_frac <= p.max_area_frac):
        return None

    rect = cv2.minAreaRect(q)
    fill = area / max(1e-6, quad_area(cv2.boxPoints(rect)))
    if fill < p.min_fill:
        return None

    sw, sh = side_lengths(q)
    if sh <= 1:
        return None
    aspect = sw / sh
    if not (p.min_aspect <= aspect <= p.max_aspect):
        return None

    cos = corner_cos(q)
    if cos > p.max_corner_cos:
        return None

    # how much of the quad is the segmented object (precision) and how much
    # of the object the quad covers (recall)
    region = cand["region_mask"]
    inside = polygon_mask((ev.h, ev.w), q) > 0
    region_on = region > 0
    inter = int((inside & region_on).sum())
    if inter == 0:
        return None
    precision = inter / float(inside.sum())
    recall = inter / float(region_on.sum())
    if precision < 0.70:
        return None
    if cand.get("source") != "trimmed" and recall < 0.78:
        return None

    line_support = ev.quad_support(q)
    if line_support < p.min_line_support:
        return None

    interior_bg = ev.interior_bg(q)
    if interior_bg > p.max_interior_bg and precision < 0.9:
        return None

    # a bright vertical gap through the quad usually means two books; it can
    # also be a glossy highlight on the wrap, so only score it down
    seam = ev.interior_seam(q)

    # perimeter must sit on real edges too
    edge_mask = (ev.gmag > 70).astype(np.uint8)
    edge_mask = cv2.dilate(edge_mask, np.ones((3, 3), np.uint8))
    total = hit = 0
    for k in range(4):
        a, b = q[k], q[(k + 1) % 4]
        n = max(10, int(np.linalg.norm(b - a) / 3))
        for t in np.linspace(0.04, 0.96, n):
            x, y = a + t * (b - a)
            ix, iy = int(round(x)), int(round(y))
            if 0 <= ix < ev.w and 0 <= iy < ev.h:
                total += 1
                hit += int(edge_mask[iy, ix] > 0)
    edge_support = hit / total if total else 0.0
    if edge_support < p.min_edge_support:
        return None

    gold = ev.gold_ratio(q)
    sharp = ev.sharpness(q)
    contrast = ev.contrast(q)

    aspect_score = math.exp(-((math.log(aspect / 0.74)) / 0.30) ** 2)
    sub = {
        "line": line_support,
        "edge": edge_support,
        "area": min(1.0, area_frac / 0.09) *
                (1.0 - max(0.0, (area_frac - 0.70) / 0.30) * 0.5),
        "coverage": 0.5 * (precision + recall),
        "aspect": aspect_score,
        "angle": max(0.0, 1.0 - cos / 0.45),
        "contrast": min(1.0, contrast / 0.30),
        "gold": min(1.0, gold / 0.06),
        "sharpness": sharp,
    }
    norm = sum(p.weights.values()) or 1.0
    score = sum(p.weights[k] * v for k, v in sub.items()) / norm
    score *= (1.0 - 0.15 * interior_bg) * (1.0 - 0.15 * seam)

    return {
        "quad": q,
        "score": float(score),
        "area_frac": area_frac,
        "aspect": aspect,
        "fill": fill,
        "cos": cos,
        "precision": precision,
        "recall": recall,
        "line_support": line_support,
        "edge_support": edge_support,
        "interior_bg": interior_bg,
        "seam": seam,
        "gold": gold,
        "sharpness": sharp,
        "contrast": contrast,
        "source": cand["source"],
        "sub": sub,
    }


def suppress(results: list[dict], p: Params) -> list[dict]:
    kept: list[dict] = []
    for r in results:
        if r["score"] < p.min_score:
            continue
        if p.require_gold and r["gold"] < 0.012:
            continue
        bad = False
        for k in kept:
            iou = quad_iou(r["quad"], k["quad"])
            if iou > p.iou_suppress:
                bad = True
                break
            # an inner ornament frame of the same cover
            if iou > 0.10 and r["area_frac"] < 0.75 * k["area_frac"]:
                bad = True
                break
        if not bad:
            kept.append(r)
    return kept


# ---------------------------------------------------------------------------
# Output
# ---------------------------------------------------------------------------

def warp_cover(bgr: np.ndarray, q: np.ndarray) -> np.ndarray:
    q = order_quad(q)
    tl, tr, br, bl = q
    w = int(round(max(np.linalg.norm(tr - tl), np.linalg.norm(br - bl))))
    h = int(round(max(np.linalg.norm(bl - tl), np.linalg.norm(br - tr))))
    w, h = max(w, 24), max(h, 24)
    dst = np.array([[0, 0], [w - 1, 0], [w - 1, h - 1], [0, h - 1]],
                   np.float32)
    M = cv2.getPerspectiveTransform(q.astype(np.float32), dst)
    return cv2.warpPerspective(bgr, M, (w, h), flags=cv2.INTER_CUBIC)


def annotate(bgr: np.ndarray, results: list[dict]) -> np.ndarray:
    out = bgr.copy()
    for i, r in enumerate(results):
        q = order_quad(r["quad"]).astype(np.int32)
        colour = (60, 220, 60) if i == 0 else (0, 180, 255)
        cv2.polylines(out, [q], True, colour, 3, cv2.LINE_AA)
        for pt in q:
            cv2.circle(out, tuple(int(v) for v in pt), 5, (0, 0, 255), -1,
                       cv2.LINE_AA)
        label = f"#{i + 1} cover {r['score']:.2f}"
        x, y = (int(v) for v in q[0])
        (tw, th), _ = cv2.getTextSize(label, cv2.FONT_HERSHEY_SIMPLEX, 0.6, 2)
        y = max(th + 8, y)
        cv2.rectangle(out, (x, y - th - 8), (x + tw + 8, y + 4), colour, -1)
        cv2.putText(out, label, (x + 4, y - 4), cv2.FONT_HERSHEY_SIMPLEX,
                    0.6, (0, 0, 0), 2, cv2.LINE_AA)
    return out


# ---------------------------------------------------------------------------
# Pipeline
# ---------------------------------------------------------------------------

def detect(bgr: np.ndarray, p: Params, debug_dir: Path | None = None
           ) -> list[dict]:
    h, w = bgr.shape[:2]
    scale = min(1.0, p.work_size / max(h, w))
    work = cv2.resize(bgr, None, fx=scale, fy=scale,
                      interpolation=cv2.INTER_AREA) if scale < 1.0 else bgr
    ev = Evidence(work)

    cands = region_candidates(ev, p)
    if not cands:
        # GrabCut found nothing usable (unusual framing or background):
        # fall back to quadrilaterals found directly on edges
        cands = contour_candidates(ev, p)

    results = [m for m in (measure(ev, c, p) for c in cands) if m]
    results.sort(key=lambda r: -r["score"])
    results = suppress(results, p)
    if p.top:
        results = results[:p.top]

    inv = 1.0 / scale
    for r in results:
        r["quad"] = order_quad(r["quad"] * inv)
        x, y, bw, bh = cv2.boundingRect(r["quad"].astype(np.int32))
        r["bbox"] = [int(x), int(y), int(bw), int(bh)]

    if debug_dir is not None:
        debug_dir.mkdir(parents=True, exist_ok=True)
        mask = foreground_mask(work, p)
        mask = drop_border_background(mask, ev)
        mask = cut_background_seams(mask, ev)
        cv2.imwrite(str(debug_dir / "debug_mask.png"), mask * 255)
        cv2.imwrite(str(debug_dir / "debug_gradient.png"),
                    np.clip(ev.gmag, 0, 255).astype(np.uint8))
        vis = work.copy()
        for c in cands:
            cv2.polylines(vis, [order_quad(c["quad"]).astype(np.int32)],
                          True, (0, 255, 255), 1)
        cv2.imwrite(str(debug_dir / "debug_candidates.jpg"), vis)
    return results


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(
        description="Detect Islamic book covers and save straightened crops.")
    ap.add_argument("image", type=Path)
    ap.add_argument("-o", "--out", type=Path, default=Path("output"))
    ap.add_argument("--top", type=int, default=0,
                    help="keep at most N covers (0 = all)")
    ap.add_argument("--min-area", type=float, default=0.020,
                    help="minimum cover area as a fraction of the image")
    ap.add_argument("--min-aspect", type=float, default=0.45,
                    help="minimum cover width/height (lowers to keep spines)")
    ap.add_argument("--min-score", type=float, default=0.50,
                    help="drop detections scoring below this (0-1)")
    ap.add_argument("--require-gold", action="store_true",
                    help="only accept covers containing gold ornamentation")
    ap.add_argument("--debug", action="store_true",
                    help="dump the mask, gradient map and all candidates")
    args = ap.parse_args(argv)

    bgr = cv2.imread(str(args.image), cv2.IMREAD_COLOR)
    if bgr is None:
        print(f"error: cannot read {args.image}", file=sys.stderr)
        return 1

    p = Params(min_area_frac=args.min_area, min_aspect=args.min_aspect,
               top=args.top, min_score=args.min_score,
               require_gold=args.require_gold)
    results = detect(bgr, p, args.out if args.debug else None)

    args.out.mkdir(parents=True, exist_ok=True)
    cv2.imwrite(str(args.out / "annotated.jpg"), annotate(bgr, results))

    payload = {"image": str(args.image), "covers": []}
    for i, r in enumerate(results, start=1):
        name = f"cover_{i:02d}.jpg"
        cv2.imwrite(str(args.out / name), warp_cover(bgr, r["quad"]))
        payload["covers"].append({
            "file": name,
            "score": round(r["score"], 4),
            "polygon": [[round(float(px), 1), round(float(py), 1)]
                        for px, py in order_quad(r["quad"])],
            "bbox": r["bbox"],
            "aspect": round(r["aspect"], 3),
            "gold": round(r["gold"], 4),
            "line_support": round(r["line_support"], 3),
            "edge_support": round(r["edge_support"], 3),
        })
        print(f"cover {i}: score={r['score']:.3f} bbox={r['bbox']} "
              f"aspect={r['aspect']:.2f} gold={r['gold']:.3f} "
              f"-> {args.out / name}")

    (args.out / "covers.json").write_text(
        json.dumps(payload, indent=2, ensure_ascii=False))
    if not results:
        print("no covers found", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
