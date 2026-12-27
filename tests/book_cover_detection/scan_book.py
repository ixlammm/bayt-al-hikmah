#!/usr/bin/env python3
"""
One-shot pipeline: photo -> straightened cover -> upscaled writing lines.

    python3 scan_book.py test.jpg -o out/scan

Steps (each one is also available on its own):
  1. detect_book_covers.detect finds the cover in the photo,
  2. the cover is perspective-corrected and saved,
  3. detect_writings finds the text lines on the crop,
  4. every line is upscaled (Real-ESRGAN when models/ has the ONNX file,
     Lanczos + CLAHE otherwise) and saved.

Output for a single cover:

    annotated.jpg        photo with the cover outline
    cover.jpg            straightened cover
    cover_enhanced.jpg   cover at output scale with the upscaled lines in place
    cover_writings.jpg   cover with the detected lines outlined
    writing_01.png ...   one upscaled image per line
    writings_sheet.jpg   all lines stacked
    result.json          cover quad + line boxes + scores

When more than one cover is processed (--covers), each cover gets its own
subdirectory (cover_01/, cover_02/, ...) and the photo-level files stay in the
output root.

Requires: opencv-python(-headless), numpy
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

import cv2

from detect_book_covers import Params as CoverParams
from detect_book_covers import annotate as annotate_covers
from detect_book_covers import detect as detect_covers
from detect_book_covers import order_quad, warp_cover
from detect_writings import Params as WritingParams
from detect_writings import Upscaler
from detect_writings import annotate as annotate_writings
from detect_writings import (compose_enhanced_cover, contact_sheet,
                             crop_line, detect_writings)
from detect_writings import sharpen_lightly


def writing_entries(cover, params, upscaler, out_dir: Path,
                    verbose: bool = True) -> tuple[list[dict], list[tuple]]:
    """Detect, upscale and save the writing lines of one cover."""
    lines, _ = detect_writings(cover, params)
    entries = []
    crops = []
    placements = []
    for i, line in enumerate(lines, start=1):
        crop, box = crop_line(cover, line, params,
                              prev_line=lines[i - 2] if i > 1 else None,
                              next_line=lines[i] if i < len(lines) else None)
        if crop.size == 0 or crop.shape[0] < 2 or crop.shape[1] < 2:
            continue
        big = sharpen_lightly(upscaler(crop))
        name = f"writing_{i:02d}.png"
        cv2.imwrite(str(out_dir / name), big)
        crops.append(big)
        placements.append((box, big))
        entries.append({
            "file": name,
            "box": [int(v) for v in box],
            "height": int(line["h"]),
            "aspect": float(round(line["w"] / max(1, line["h"]), 2)),
            "parts": int(line["parts"]),
            "output_size": [int(big.shape[1]), int(big.shape[0])],
        })
        if verbose:
            print(f"  writing {i}: box={tuple(int(v) for v in box)} "
                  f"h={line['h']} -> {out_dir / name} "
                  f"({big.shape[1]}x{big.shape[0]})")
    if crops:
        cv2.imwrite(str(out_dir / "writings_sheet.jpg"),
                    contact_sheet(crops))
    cv2.imwrite(str(out_dir / "cover_writings.jpg"),
                annotate_writings(cover, lines))
    return entries, placements


def process_cover(bgr, cover: dict, out_dir: Path, p: WritingParams,
                  upscaler: Upscaler, verbose: bool = True) -> dict:
    out_dir.mkdir(parents=True, exist_ok=True)
    crop = warp_cover(bgr, cover["quad"])
    cv2.imwrite(str(out_dir / "cover.jpg"), crop)
    if verbose:
        print(f"  cover: {crop.shape[1]}x{crop.shape[0]} "
              f"(score {cover['score']:.3f}) -> {out_dir / 'cover.jpg'}")
    writings, placements = writing_entries(crop, p, upscaler, out_dir,
                                           verbose=verbose)
    enhanced = compose_enhanced_cover(crop, upscaler, placements, p.scale)
    cv2.imwrite(str(out_dir / "cover_enhanced.jpg"), enhanced,
                [cv2.IMWRITE_JPEG_QUALITY, 95])
    if verbose:
        print(f"  enhanced cover: {enhanced.shape[1]}x{enhanced.shape[0]} "
              f"-> {out_dir / 'cover_enhanced.jpg'}")
    return {
        "cover_file": str((out_dir / "cover.jpg").relative_to(out_dir)),
        "cover_score": round(float(cover["score"]), 4),
        "cover_polygon": [[round(float(x), 1), round(float(y), 1)]
                          for x, y in order_quad(cover["quad"])],
        "cover_size": [int(crop.shape[1]), int(crop.shape[0])],
        "enhanced_cover": {
            "file": "cover_enhanced.jpg",
            "size": [int(enhanced.shape[1]), int(enhanced.shape[0])],
        },
        "writings": writings,
        "writings_debug": "cover_writings.jpg",
    }


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(
        description="Crop the book cover from a photo and upscale the "
                    "writing on it.")
    ap.add_argument("image", type=Path)
    ap.add_argument("-o", "--out", type=Path, default=Path("scan"))
    ap.add_argument("--covers", type=int, default=1,
                    help="process at most N covers (0 = all found)")
    ap.add_argument("--min-aspect", type=float, default=0.45,
                    help="minimum cover width/height (lower to keep spines)")
    ap.add_argument("--scale", type=int, default=4,
                    help="upscale factor for the writing")
    ap.add_argument("--classical", action="store_true",
                    help="classical upscaler only (no ONNX model)")
    ap.add_argument("--sr-model", type=Path, default=None,
                    help="path to a Real-ESRGAN ONNX model")
    ap.add_argument("--debug", action="store_true",
                    help="also write the cover-detection debug maps")
    args = ap.parse_args(argv)

    bgr = cv2.imread(str(args.image), cv2.IMREAD_COLOR)
    if bgr is None:
        print(f"error: cannot read {args.image}", file=sys.stderr)
        return 1

    default_model = Path(__file__).with_name("models") / \
        "realesr-general-x4v3.onnx"
    sr_model = None
    if not args.classical:
        sr_model = args.sr_model or (default_model
                                     if default_model.exists() else None)

    args.out.mkdir(parents=True, exist_ok=True)
    cover_p = CoverParams(top=args.covers,
                          min_aspect=args.min_aspect)
    write_p = WritingParams(scale=max(1, args.scale), sr_model=sr_model)
    upscaler = Upscaler(write_p)

    covers = detect_covers(bgr, cover_p, args.out if args.debug else None)
    if not covers:
        print("no cover found", file=sys.stderr)
        return 2

    cv2.imwrite(str(args.out / "annotated.jpg"), annotate_covers(bgr, covers))

    multiple = len(covers) > 1
    payload = {
        "image": str(args.image),
        "upscaler": "real-esrgan" if upscaler.net is not None else
        "lanczos+clahe",
        "covers": [],
    }
    for i, cover in enumerate(covers, start=1):
        if multiple:
            out_dir = args.out / f"cover_{i:02d}"
            print(f"cover {i}/{len(covers)}:")
        else:
            out_dir = args.out
        entry = process_cover(bgr, cover, out_dir, write_p, upscaler)
        entry["index"] = i
        if multiple:
            entry["directory"] = out_dir.name
        payload["covers"].append(entry)

    (args.out / "result.json").write_text(
        json.dumps(payload, indent=2, ensure_ascii=False))

    total = sum(len(c["writings"]) for c in payload["covers"])
    print(f"done: {len(payload['covers'])} cover(s), {total} writing line(s), "
          f"upscaler={payload['upscaler']}, output={args.out}")
    if total == 0:
        print("warning: no writing lines were found on the cover",
              file=sys.stderr)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
