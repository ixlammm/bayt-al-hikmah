#!/usr/bin/env python3
"""
Run the fine-tuned yolo11n-obb cover detector on an image, a folder or a
list file and save annotated copies.

    python3 predict_obb.py --model runs/obb/runs_obb/yolo11n_obb_covers/weights/best.pt \
        --source images -o out_obb --conf 0.25
"""

from __future__ import annotations

import argparse
from pathlib import Path


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[1])
    ap.add_argument("--model", type=Path,
                    default=Path("runs/obb/runs_obb/yolo11n_obb_covers/weights/best.pt"))
    ap.add_argument("--source", type=Path, required=True,
                    help="image file, folder, or .txt list of images")
    ap.add_argument("-o", "--out", type=Path, default=Path("out_obb"))
    ap.add_argument("--conf", type=float, default=0.25)
    ap.add_argument("--imgsz", type=int, default=640)
    ap.add_argument("--device", default="0")
    args = ap.parse_args(argv)

    import torch
    from ultralytics import YOLO

    device = args.device
    if device != "cpu" and not torch.cuda.is_available():
        device = "cpu"

    model = YOLO(str(args.model))
    results = model.predict(
        source=str(args.source),
        conf=args.conf,
        imgsz=args.imgsz,
        device=device,
        save=True,
        project=str(args.out.parent.resolve()),
        name=args.out.name,
        exist_ok=True,
        verbose=False,
    )
    n_with = 0
    for res in results:
        k = len(res.obb) if res.obb is not None else 0
        n_with += 1 if k else 0
        boxes = []
        if k:
            xy = res.obb.xyxyxyxy.cpu().numpy()
            cf = res.obb.conf.cpu().numpy()
            for quad, c in zip(xy, cf):
                boxes.append({"conf": round(float(c), 3),
                              "quad": quad.round(1).tolist()})
        print(f"{Path(res.path).name}: {k} cover(s)", 
              [b["conf"] for b in boxes])
    print(f"{n_with}/{len(results)} images with a detection -> "
          f"{args.out.resolve()}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
