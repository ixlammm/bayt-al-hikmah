#!/usr/bin/env python3
"""
CVAT helper for the book-cover annotation loop.

  setup   create the project/label and a task with all images, then import
          the detector's predictions as annotations so they can be corrected
          in the CVAT UI.
  preannotate  (re)run predictions for an existing task and import them.
  export  export the corrected annotations from CVAT as a YOLO-OBB dataset.

Requires the CVAT server (see ../cvat, http://localhost:8080) and cvat-sdk.

Examples:
    python3 cvat_tool.py setup --images all_images --predictor model
    python3 cvat_tool.py export --task-id 1 -o obb_dataset_cvat
"""

from __future__ import annotations

import argparse
import io
import os
import shutil
import sys
import tempfile
import zipfile
from pathlib import Path

import cv2
import numpy as np

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))

LABEL_NAME = "book_cover"
OBB_FORMAT = "Ultralytics YOLO Oriented Bounding Boxes 1.0"


def connect(url: str, user: str, password: str):
    from cvat_sdk import make_client
    return make_client(url, credentials=(user, password))


def ensure_project(client, name: str):
    from cvat_sdk.api_client import models
    for p in client.projects.list():
        if p.name == name:
            return p
    spec = models.ProjectWriteRequest(
        name=name,
        labels=[models.PatchedLabelRequest(name=LABEL_NAME, color="#2e7d32",
                                           type="any", attributes=[])],
    )
    proj = client.projects.create(spec)
    print(f"project '{name}' created (id {proj.id})")
    return proj


def ensure_task(client, project, name: str, images: list[Path],
                upload: bool = True):
    from cvat_sdk.api_client import models
    for t in client.tasks.list():
        if t.name == name and t.project_id == project.id:
            return t, False
    spec = models.TaskWriteRequest(name=name, project_id=project.id)
    task = client.tasks.create_from_data(spec=spec, resources=images)
    print(f"task '{name}' created (id {task.id}, {task.size} images)")
    return task, True


# ---------------------------------------------------------------------------
# Predictions
# ---------------------------------------------------------------------------

def _order(pts):
    pts = np.asarray(pts, np.float32).reshape(4, 2)
    s = pts.sum(1)
    d = np.diff(pts, axis=1).ravel()
    return np.array([pts[np.argmin(s)], pts[np.argmin(d)],
                     pts[np.argmax(s)], pts[np.argmax(d)]], np.float32)


def predict_model(files: list[Path], model_path: Path, conf: float,
                  imgsz: int, device: str) -> dict[str, list]:
    from ultralytics import YOLO
    import torch
    if device != "cpu" and not torch.cuda.is_available():
        device = "cpu"
    model = YOLO(str(model_path))
    out: dict[str, list] = {}
    BATCH = 32
    for i in range(0, len(files), BATCH):
        chunk = files[i:i + BATCH]
        results = model.predict(source=[str(f) for f in chunk], conf=conf,
                                imgsz=imgsz, device=device, verbose=False)
        for f, res in zip(chunk, results):
            boxes = []
            if res.obb is not None and len(res.obb):
                xy = res.obb.xyxyxyxy.cpu().numpy()
                cf = res.obb.conf.cpu().numpy()
                for q, c in zip(xy, cf):
                    boxes.append((_order(q), float(c)))
            out[f.name] = boxes
    return out


def predict_heuristic(files: list[Path], conf: float) -> dict[str, list]:
    import detect_book_covers as d
    from multiprocessing import Pool

    def one(path_str):
        img = cv2.imread(path_str)
        if img is None:
            return os.path.basename(path_str), []
        res = d.detect(img, d.Params())
        return os.path.basename(path_str), [(_order(r["quad"]), float(r["score"]))
                                             for r in res]

    with Pool(min(8, os.cpu_count() or 1)) as pool:
        return dict(pool.map(one, [str(f) for f in files], chunksize=4))


def write_obb_zip(files: list[Path], preds: dict[str, list], zip_path: Path,
                  include_images: bool = False) -> int:
    """Ultralytics YOLO-OBB layout: data.yaml + images/ + labels/."""
    n = 0
    with zipfile.ZipFile(zip_path, "w", zipfile.ZIP_DEFLATED) as z:
        z.writestr("data.yaml",
                   "path: .\ntrain: images/train\n"
                   "names:\n  0: book_cover\n")
        for f in files:
            boxes = preds.get(f.name, [])
            lines = []
            for quad, score in boxes:
                img = cv2.imread(str(f))
                h, w = img.shape[:2]
                vals = []
                for x, y in quad:
                    vals += [min(1.0, max(0.0, x / w)),
                             min(1.0, max(0.0, y / h))]
                lines.append("0 " + " ".join(f"{v:.6f}" for v in vals))
                n += 1
            z.writestr(f"labels/train/{f.stem}.txt",
                       "\n".join(lines) + ("\n" if lines else ""))
            if include_images:
                z.write(f, f"images/train/{f.name}")
    return n


# ---------------------------------------------------------------------------
# Commands
# ---------------------------------------------------------------------------

def cmd_setup(args):
    client = connect(args.url, args.user, args.password)
    with client:
        files = sorted(p for p in args.images.iterdir()
                       if p.suffix.lower() in (".jpg", ".jpeg", ".png"))
        project = ensure_project(client, args.project)
        task, created = ensure_task(client, project, args.task, files)
        print(f"CVAT task: {args.url}/tasks/{task.id}")
        if created and args.predictor != "none":
            cmd_preannotate(args, client=client, task=task, files=files)
        elif not created:
            print("task already exists; annotations left untouched "
                  "(use preannotate --task-id to redo them)")
    return 0


def cmd_preannotate(args, client=None, task=None, files=None):
    own_client = client is None
    if own_client:
        client = connect(args.url, args.user, args.password)
        client.__enter__()
    try:
        if task is None:
            task = client.tasks.retrieve(args.task_id)
        if files is None:
            files = sorted(p for p in args.images.iterdir()
                           if p.suffix.lower() in (".jpg", ".jpeg", ".png"))
        print(f"running {args.predictor} predictor on {len(files)} images...")
        if args.predictor == "heuristic":
            preds = predict_heuristic(files, args.conf)
        else:
            preds = predict_model(files, args.model, args.conf, args.imgsz,
                                  args.device)
        n = sum(len(v) for v in preds.values())
        print(f"{n} boxes over {sum(1 for v in preds.values() if v)} images")
        tmp = Path(tempfile.mkdtemp(prefix="cvat_obb_"))
        zpath = tmp / "predictions.zip"
        write_obb_zip(files, preds, zpath, include_images=True)
        task.import_annotations(OBB_FORMAT, str(zpath),
                                import_mode="replace" if args.replace else None)
        print("predictions imported into task", task.id)
        shutil.rmtree(tmp, ignore_errors=True)
    finally:
        if own_client:
            client.__exit__(None, None, None)
    return 0


def cmd_export(args):
    client = connect(args.url, args.user, args.password)
    with client:
        if args.task_id:
            target = client.tasks.retrieve(args.task_id)
        else:
            target = next(t for t in client.tasks.list()
                          if t.name == args.task_name)
        out = args.out
        if out.exists():
            shutil.rmtree(out)
        out.mkdir(parents=True)
        zip_path = out / "export.zip"
        target.export_dataset(OBB_FORMAT, str(zip_path), include_images=True)
        raw = out / "raw"
        with zipfile.ZipFile(zip_path) as z:
            z.extractall(raw)
        # CVAT/OBB export puts everything under the "train" subset
        img_dir = next(raw.rglob("images/train"), None) or \
            next(raw.rglob("images"), None)
        lbl_dir = next(raw.rglob("labels/train"), None) or \
            next(raw.rglob("labels"), None)
        if img_dir is None:
            print("no images found in export", file=sys.stderr)
            return 1
        pairs = []
        for img in sorted(img_dir.iterdir()):
            if img.suffix.lower() not in (".jpg", ".jpeg", ".png"):
                continue
            lbl = (lbl_dir / (img.stem + ".txt")) if lbl_dir else None
            if lbl is not None and not lbl.exists():
                continue
            pairs.append((img, lbl))
        import random
        random.Random(args.seed).shuffle(pairs)
        n_val = max(1, int(round(len(pairs) * args.val_frac))) if len(pairs) > 1 else 0
        splits = {"val": pairs[:n_val], "train": pairs[n_val:]}
        for split, items in splits.items():
            (out / "images" / split).mkdir(parents=True, exist_ok=True)
            (out / "labels" / split).mkdir(parents=True, exist_ok=True)
            for img, lbl in items:
                shutil.copy2(img, out / "images" / split / img.name)
                dst = out / "labels" / split / (img.stem + ".txt")
                if lbl is not None and lbl.exists():
                    shutil.copy2(lbl, dst)
                else:
                    dst.write_text("")
        shutil.rmtree(raw, ignore_errors=True)
        zip_path.unlink(missing_ok=True)
        (out / "data.yaml").write_text(
            f"path: {out.resolve()}\n"
            f"train: images/train\n"
            f"val: images/val\n"
            f"names:\n  0: book_cover\n")
        print(f"exported {len(pairs)} images: "
              f"{len(splits['train'])} train / {len(splits['val'])} val -> {out}")
    return 0


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[1])
    sub = ap.add_subparsers(dest="cmd", required=True)

    def common(p):
        p.add_argument("--url", default="http://localhost:8080")
        p.add_argument("--user", default="admin")
        p.add_argument("--password", default="bookcovers123")

    p = sub.add_parser("setup")
    common(p)
    p.add_argument("--images", type=Path, default=Path("all_images"))
    p.add_argument("--project", default="Book Covers")
    p.add_argument("--task", default="Book covers - all_images")
    p.add_argument("--predictor", choices=("model", "heuristic", "none"),
                   default="model")
    p.set_defaults(func=cmd_setup)

    p = sub.add_parser("preannotate")
    common(p)
    p.add_argument("--task-id", type=int, required=True)
    p.add_argument("--images", type=Path, default=Path("all_images"))
    p.add_argument("--predictor", choices=("model", "heuristic"), default="model")
    p.add_argument("--model", type=Path,
                   default=Path("runs/obb/runs_obb/yolo11n_obb_covers/weights/best.pt"))
    p.add_argument("--conf", type=float, default=0.10)
    p.add_argument("--imgsz", type=int, default=640)
    p.add_argument("--device", default="0")
    p.add_argument("--replace", action="store_true",
                   help="replace existing annotations instead of appending")
    p.set_defaults(func=cmd_preannotate)

    p = sub.add_parser("export")
    common(p)
    p.add_argument("--task-id", type=int, default=None)
    p.add_argument("--task-name", default="Book covers - all_images")
    p.add_argument("-o", "--out", type=Path, default=Path("obb_dataset_cvat"))
    p.add_argument("--val-frac", type=float, default=0.15)
    p.add_argument("--seed", type=int, default=0)
    p.set_defaults(func=cmd_export)

    # defaults used by setup -> preannotate call
    args = ap.parse_args(argv)
    for k, v in dict(model=Path("runs/obb/runs_obb/yolo11n_obb_covers/weights/best.pt"),
                     conf=0.10, imgsz=640, device="0",
                     replace=False).items():
        if not hasattr(args, k):
            setattr(args, k, v)
    return args.func(args)


if __name__ == "__main__":
    raise SystemExit(main())
