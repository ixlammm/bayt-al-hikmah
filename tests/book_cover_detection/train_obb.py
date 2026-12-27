#!/usr/bin/env python3
"""
Fine-tune yolo11n-obb on the curated book-cover OBB dataset.

    python3 train_obb.py --data obb_dataset/data.yaml --epochs 80 --imgsz 640

Starts from the COCO-pretrained yolo11n-obb.pt (downloaded by Ultralytics on
first use) and writes runs to runs_obb/<name>/: weights, metrics plots and
results.csv.
"""

from __future__ import annotations

import argparse
from pathlib import Path


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[1])
    ap.add_argument("--data", type=Path, default=Path("obb_dataset/data.yaml"))
    ap.add_argument("--model", default="yolo11n-obb.pt")
    ap.add_argument("--epochs", type=int, default=80)
    ap.add_argument("--imgsz", type=int, default=640)
    ap.add_argument("--batch", type=int, default=4)
    ap.add_argument("--workers", type=int, default=4)
    ap.add_argument("--patience", type=int, default=30)
    ap.add_argument("--device", default="0", help="'0' for GPU, 'cpu' to force CPU")
    ap.add_argument("--name", default="yolo11n_obb_covers")
    ap.add_argument("--project", default="runs_obb")
    args = ap.parse_args(argv)

    import torch
    from ultralytics import YOLO

    device = args.device
    if device != "cpu" and not torch.cuda.is_available():
        print("CUDA not available, falling back to CPU")
        device = "cpu"

    model = YOLO(args.model)
    model.train(
        data=str(args.data),
        epochs=args.epochs,
        imgsz=args.imgsz,
        batch=args.batch,
        workers=args.workers,
        patience=args.patience,
        device=device,
        project=args.project,
        name=args.name,
        exist_ok=True,
        seed=0,
        deterministic=True,
        pretrained=True,
        optimizer="auto",
        cos_lr=True,
        close_mosaic=10,
        cache=False,
        plots=True,
        verbose=True,
    )
    metrics = model.val(data=str(args.data), imgsz=args.imgsz, device=device,
                        project=args.project, name=args.name + "_val",
                        exist_ok=True)
    print("mAP50   :", float(metrics.box.map50))
    print("mAP50-95:", float(metrics.box.map))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
