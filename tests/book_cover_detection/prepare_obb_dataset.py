#!/usr/bin/env python3
"""
Build a YOLO-OBB dataset from the book-cover detector's best detections.

Runs detect_book_covers over every image in a folder, keeps only the
detections that are "very good" (high score, clean geometry, landscape-free
cover shape, strong edges, writing found inside and not clipped), and writes
the result in Ultralytics OBB format:

    dataset/
      images/train/*.jpg  images/val/*.jpg
      labels/train/*.txt  labels/val/*.txt   (class x1 y1 x2 y2 x3 y3 x4 y4)
      data.yaml
      selected.json       score + metrics per kept image
      report.csv          every image and why it was kept or dropped

Usage:
    python3 prepare_obb_dataset.py all_images -o obb_dataset \
        --exclude excluded.txt --val-frac 0.15 --seed 0
"""

from __future__ import annotations

import argparse
import csv
import json
import math
import os
import random
import shutil
import sys
import time
from multiprocessing import Pool
from pathlib import Path

import cv2
import numpy as np

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))

# ---------------------------------------------------------------------------
# "Very good" thresholds
# ---------------------------------------------------------------------------
GATES = dict(
    min_score=0.85,
    aspect=(0.50, 0.98),
    min_line_support=0.80,
    min_edge_support=0.88,
    min_precision=0.90,
    min_recall=0.85,
    max_corner_cos=0.18,
    max_seam=0.50,
    area=(0.06, 0.88),
    min_fill=0.85,
    min_writings=3,
)


def _detect_one(path_str: str) -> dict:
    import detect_book_covers as d
    try:
        img = cv2.imread(path_str)
        if img is None:
            return {"file": os.path.basename(path_str), "error": "unreadable"}
        res = d.detect(img, d.Params())
        if not res:
            return {"file": os.path.basename(path_str), "n": 0}
        r = res[0]
        q = np.asarray(r["quad"], np.float32)
        out = {"file": os.path.basename(path_str), "n": len(res),
               "score": float(r["score"]), "aspect": float(r["aspect"]),
               "area_frac": float(r["area_frac"]),
               "line_support": float(r["line_support"]),
               "edge_support": float(r["edge_support"]),
               "precision": float(r["precision"]),
               "recall": float(r["recall"]), "cos": float(r["cos"]),
               "fill": float(r["fill"]), "seam": float(r["seam"]),
               "quad": [[float(x), float(y)] for x, y in q],
               "size": [int(img.shape[1]), int(img.shape[0])]}
        import detect_writings as dw
        crop = d.warp_cover(img, q)
        if crop.shape[0] >= 40 and crop.shape[1] >= 30:
            lines, _ = dw.detect_writings(crop, dw.Params())
            h, w = crop.shape[:2]
            clipped = any(l["x"] <= 2 or l["y"] <= 2 or l["x1"] >= w - 2 or
                          l["y1"] >= h - 2 for l in lines)
            out["writings"] = len(lines)
            out["writings_clipped"] = bool(clipped)
        else:
            out["writings"] = 0
            out["writings_clipped"] = True
        return out
    except Exception as exc:  # pragma: no cover
        return {"file": os.path.basename(path_str), "error": repr(exc)}


def rejection_reasons(r: dict, g: dict) -> list[str]:
    reasons = []
    if r.get("error"):
        return ["error: " + r["error"]]
    if r.get("n", 0) == 0:
        return ["no cover found"]
    if r["score"] < g["min_score"]:
        reasons.append(f"score {r['score']:.2f}")
    if not (g["aspect"][0] <= r["aspect"] <= g["aspect"][1]):
        reasons.append(f"aspect {r['aspect']:.2f}")
    if r["line_support"] < g["min_line_support"]:
        reasons.append(f"line {r['line_support']:.2f}")
    if r["edge_support"] < g["min_edge_support"]:
        reasons.append(f"edge {r['edge_support']:.2f}")
    if r["precision"] < g["min_precision"]:
        reasons.append(f"precision {r['precision']:.2f}")
    if r["recall"] < g["min_recall"]:
        reasons.append(f"recall {r['recall']:.2f}")
    if r["cos"] > g["max_corner_cos"]:
        reasons.append(f"cos {r['cos']:.2f}")
    if r["seam"] > g["max_seam"]:
        reasons.append(f"seam {r['seam']:.2f}")
    if not (g["area"][0] <= r["area_frac"] <= g["area"][1]):
        reasons.append(f"area {r['area_frac']:.2f}")
    if r["fill"] < g["min_fill"]:
        reasons.append(f"fill {r['fill']:.2f}")
    if r.get("writings", 0) < g["min_writings"]:
        reasons.append(f"writings {r.get('writings', 0)}")
    if r.get("writings_clipped", False):
        reasons.append("writings clipped")
    return reasons


def yolo_obb_line(quad: list[list[float]], size: list[int]) -> str:
    w, h = size
    vals = []
    for x, y in quad:
        vals.append(min(1.0, max(0.0, x / w)))
        vals.append(min(1.0, max(0.0, y / h)))
    return "0 " + " ".join(f"{v:.6f}" for v in vals)


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[1])
    ap.add_argument("images", type=Path)
    ap.add_argument("-o", "--out", type=Path, default=Path("obb_dataset"))
    ap.add_argument("--exclude", type=Path, default=None,
                    help="text file with image names rejected after review")
    ap.add_argument("--val-frac", type=float, default=0.15)
    ap.add_argument("--seed", type=int, default=0)
    ap.add_argument("--workers", type=int, default=8)
    ap.add_argument("--cache", type=Path, default=None,
                    help="reuse previously computed detections JSON")
    args = ap.parse_args(argv)

    files = sorted(args.images.glob("*.jpg")) + sorted(args.images.glob("*.jpeg")) \
        + sorted(args.images.glob("*.png"))
    print(f"{len(files)} images in {args.images}")
    if not files:
        return 1

    detections = None
    if args.cache and args.cache.exists():
        cached = json.loads(args.cache.read_text())
        if {r["file"] for r in cached} >= {f.name for f in files}:
            detections = cached
            print(f"reusing {len(cached)} cached detections")
    if detections is None:
        t0 = time.time()
        with Pool(args.workers) as pool:
            detections = []
            for i, r in enumerate(pool.imap_unordered(
                    _detect_one, [str(f) for f in files], chunksize=4)):
                detections.append(r)
                if (i + 1) % 50 == 0:
                    print(f"  {i + 1}/{len(files)}  {time.time() - t0:.0f}s",
                          flush=True)
        detections.sort(key=lambda r: r["file"])
        if args.cache:
            args.cache.write_text(json.dumps(detections))

    excluded = set()
    if args.exclude and args.exclude.exists():
        excluded = {ln.strip() for ln in args.exclude.read_text().splitlines()
                    if ln.strip() and not ln.startswith("#")}

    rows, kept = [], []
    for r in detections:
        reasons = rejection_reasons(r, GATES)
        if r["file"] in excluded:
            reasons.append("manual review")
        rows.append({"file": r["file"],
                     "status": "kept" if not reasons else "dropped",
                     "reasons": "; ".join(reasons),
                     "score": r.get("score", ""),
                     "aspect": r.get("aspect", ""),
                     "writings": r.get("writings", "")})
        if not reasons:
            kept.append(r)
    print(f"kept {len(kept)} of {len(detections)} detections "
          f"({len(excluded)} excluded after review)")

    random.Random(args.seed).shuffle(kept)
    n_val = max(1, int(round(len(kept) * args.val_frac))) if len(kept) > 1 else 0
    splits = {"val": kept[:n_val], "train": kept[n_val:]}

    out = args.out
    if out.exists():
        shutil.rmtree(out)
    for split, items in splits.items():
        (out / "images" / split).mkdir(parents=True, exist_ok=True)
        (out / "labels" / split).mkdir(parents=True, exist_ok=True)
        for r in items:
            src = next(f for f in files if f.name == r["file"])
            shutil.copy2(src, out / "images" / split / r["file"])
            label = yolo_obb_line(r["quad"], r["size"])
            (out / "labels" / split / (Path(r["file"]).stem + ".txt")
             ).write_text(label + "\n")

    (out / "data.yaml").write_text(
        f"path: {out.resolve()}\n"
        f"train: images/train\n"
        f"val: images/val\n"
        f"names:\n  0: book_cover\n")
    (out / "selected.json").write_text(json.dumps(kept, indent=1))
    with open(out / "report.csv", "w", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
        writer.writeheader()
        writer.writerows(rows)
    print("splits:", {k: len(v) for k, v in splits.items()})
    print("dataset written to", out.resolve())
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
