#!/usr/bin/env python3
"""
Cover scan using the fine-tuned yolo11n-obb model.

For every image: predict the cover's oriented box with the model, warp the
cover straight, detect the writing lines, upscale them with Real-ESRGAN and
write one final enhanced cover per image (flat folder).

    python3 enhance_with_obb.py --source images -o out --conf 0.15
    python3 enhance_with_obb.py --source test.jpg -o out --conf 0.15
"""

from __future__ import annotations

import argparse
import sys
from pathlib import Path

import cv2
import numpy as np

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))

from detect_book_covers import order_quad, warp_cover
from detect_writings import (Params as WritingParams, Upscaler,
                             compose_enhanced_cover, crop_line,
                             detect_writings, sharpen_lightly)


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[1])
    ap.add_argument("--source", type=Path, required=True,
                    help="image file or folder of images")
    ap.add_argument("-o", "--out", type=Path, default=Path("out"))
    ap.add_argument("--model", type=Path,
                    default=Path("runs/obb/runs_obb/yolo11n_obb_covers/weights/best.pt"))
    ap.add_argument("--conf", type=float, default=0.15)
    ap.add_argument("--imgsz", type=int, default=640)
    ap.add_argument("--scale", type=int, default=4)
    ap.add_argument("--device", default="0")
    args = ap.parse_args(argv)

    import torch
    from ultralytics import YOLO

    device = args.device
    if device != "cpu" and not torch.cuda.is_available():
        device = "cpu"

    files = [args.source] if args.source.is_file() else \
        sorted(p for p in args.source.iterdir()
               if p.suffix.lower() in (".jpg", ".jpeg", ".png"))
    model = YOLO(str(args.model))
    args.out.mkdir(parents=True, exist_ok=True)

    sr_model = HERE / "models" / "realesr-general-x4v3.onnx"
    wp = WritingParams(scale=args.scale,
                       sr_model=sr_model if sr_model.exists() else None)
    upscaler = Upscaler(wp)

    for f in files:
        img = cv2.imread(str(f))
        if img is None:
            print(f"{f.name}: unreadable")
            continue
        res = model.predict(str(f), conf=args.conf, imgsz=args.imgsz,
                            device=device, verbose=False)[0]
        if res.obb is None or not len(res.obb):
            print(f"{f.name}: no cover detected")
            continue
        quads = res.obb.xyxyxyxy.cpu().numpy()
        confs = res.obb.conf.cpu().numpy()
        best = int(np.argmax(confs))
        quad = order_quad(quads[best])
        cover = warp_cover(img, quad)

        lines, _ = detect_writings(cover, wp)
        placements, crops = [], []
        for i, line in enumerate(lines):
            crop, box = crop_line(cover, line, wp,
                                  prev_line=lines[i - 2] if i > 1 else None,
                                  next_line=lines[i] if i < len(lines) - 1
                                  else None)
            if crop.size == 0 or crop.shape[0] < 2 or crop.shape[1] < 2:
                continue
            big = sharpen_lightly(upscaler(crop))
            placements.append((box, big))
            crops.append(big)
        final = compose_enhanced_cover(cover, upscaler, placements,
                                       wp.scale)
        out_path = args.out / (f.stem + ".jpg")
        cv2.imwrite(str(out_path), final, [cv2.IMWRITE_JPEG_QUALITY, 95])
        print(f"{f.name}: conf={confs[best]:.2f} lines={len(placements)} "
              f"-> {out_path} ({final.shape[1]}x{final.shape[0]})")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
