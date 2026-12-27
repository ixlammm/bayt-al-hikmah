# Book cover detection

Three scripts:

- `scan_book.py` — **one-shot pipeline**: photo in, straightened cover and
  upscaled writing lines out.
- `detect_book_covers.py` — finds Islamic book covers in a photo, returns the
  quadrilaterals and writes perspective-corrected crops.
- `detect_writings.py` — finds the written lines on a cover crop and upscales
  them 4x (neural upscaler, or classical fallback).

They are written against `test.jpg` (a dark green cover with an ornate gold
border, standing next to a second book shown at an angle, with a Telegram
watermark over its lower part).

## Install

```bash
python3 -m pip install -r requirements.txt
```

## One-shot pipeline

```bash
python3 scan_book.py test.jpg -o out/scan
python3 scan_book.py test.jpg -o out/scan --covers 0 --min-aspect 0.18
python3 scan_book.py test.jpg -o out/scan --classical
```

Output for the usual single cover:

| file | content |
| --- | --- |
| `annotated.jpg` | photo with the cover outline |
| `cover.jpg` | straightened cover |
| `cover_enhanced.jpg` | the cover at the output scale with every upscaled writing pasted back over the original words |
| `cover_writings.jpg` | cover with the detected writing lines outlined |
| `writing_01.png ...` | one upscaled line each, top to bottom |
| `writings_sheet.jpg` | all lines stacked for a quick look |
| `result.json` | cover quad, line boxes, sizes and scores |

With more than one cover (`--covers 0`, or a lower `--min-aspect`) each cover
goes into its own `cover_01/`, `cover_02/`, ... subdirectory; `annotated.jpg`
and `result.json` stay in the output root. `--classical` skips the neural
upscaler, `--scale N` changes the magnification (`4` by default).

## Cover detection

```bash
python3 detect_book_covers.py test.jpg -o out            # detect and crop
python3 detect_book_covers.py test.jpg -o out --debug    # also dump mask/gradient/candidates
python3 detect_book_covers.py test.jpg -o out --top 1    # best cover only
```

Outputs in `-o`:

| file | content |
| --- | --- |
| `annotated.jpg` | input with the detected cover outlined, corners marked, numbered by score |
| `cover_01.jpg` | straight-on crop of the best cover (then `cover_02.jpg`, ...) |
| `covers.json` | polygon, bbox, score and quality metrics per cover |

Exit code 0 means covers were found, 2 means none, 1 means the image could not
be read. The script can also be imported:

```python
from detect_book_covers import Params, detect
covers = detect(cv2.imread("test.jpg"), Params())
```

## How it works

A plain Canny + `findContours` pass is not enough here: the two books touch, so
their silhouettes merge; the ornamental gold border creates dozens of inner
rectangles that compete with the real outline; and the watermark's horizontal
text row looks like a cover edge.

1. **Segmentation** – GrabCut separates the book bodies from the background.
   Bright unsaturated background that reaches the image border is removed
   afterwards (this also drops watermarks lying on the shelf).
2. **Splitting** – books standing side by side are split at vertical valleys of
   the foreground mask; when there is no gap in the mask (books touching), the
   split falls back to steps in the top/bottom outline of the region (a copy
   standing behind is shorter or taller) and to dark seams between spines. The
   split recurses for rows of books.
3. **Quad fitting** – starting from the minimum-area rectangle of each region,
   every side is re-fitted independently: RANSAC on the silhouette points
   proposes lines, and each candidate is ranked by how well it is supported by
   real image gradients plus how much background would end up inside the quad.
   That is what keeps the true cover edge instead of the watermark text row,
   and what recovers the occluded bottom-right corner by extending the visible
   bottom edge.
4. **Scoring / NMS** – candidates are scored on area, aspect, corner angles,
   silhouette precision/recall, edge and per-side line support, interior
   background share, gold ornament ratio, sharpness and contrast. A narrow
   bright strip running through a quad means two books, so it is rejected.
   Overlapping detections are suppressed.

## Accuracy on `test.jpg`

Ground truth was measured from the image's own edges (gradient scans along each
cover side). Detected quad vs. ground truth:

```
truth     (28.2, 105.2) (475.7, 122.0) (460.2, 646.4) (103.4, 715.5)
detected  (28.5, 105.7) (473.7, 122.8) (459.2, 647.0) (104.9, 714.6)
```

IoU 0.992, worst corner error 2.2 px on a 446 px wide cover. The same run on
transformed copies of the photo (same ground truth, transformed):

| variant | IoU | variant | IoU |
| --- | --- | --- | --- |
| original | 0.992 | rotate −9° / −5° / +3° / +7° / +9° | 0.99 |
| 0.55× / 1.5× / 2× scale | 0.97–0.99 | brighter / darker | 0.99 |
| blur σ=1.2 | 0.976 | JPEG q45 / noise | 0.99 |

## Writings (standalone)

`scan_book.py` runs this automatically. On its own, `detect_writings.py`
detects the text lines on a cover and writes an upscaled image per line.

```bash
python3 detect_writings.py out/cover_01.jpg -o out/writings
python3 detect_writings.py test.jpg --from-photo -o out/writings  # photo in
python3 detect_writings.py out/cover_01.jpg -o out/writings --classical
```

| file | content |
| --- | --- |
| `writing_01.png ...` | one upscaled line each, top to bottom |
| `writings_sheet.jpg` | all lines stacked for a quick look |
| `cover_enhanced.jpg` | the whole cover with the upscaled lines pasted back in place |
| `writings.json` | line boxes, aspect, component count, output size |
| `writings_debug.jpg` | the cover with every detected line outlined |

Text ink is extracted with a white top-hat on a contrast-normalised luminance
channel (bright lettering on the leather), the ornate frame is skipped by
working inside the border, and ink components are grouped into lines by
vertical overlap and baseline proximity. Each line is then refined against a
lower threshold so faint letters are not cut, filtered by size/aspect/component
count, cropped with a small margin and upscaled. The cover is then rebuilt at
the same scale with each upscaled line blended back over its own box (feathered
edges, so no visible seams), so the output cover carries the higher-quality
writing instead of the original blur. By default the upscaler is
Real-ESRGAN (`models/realesr-general-x4v3.onnx`, 4.9 MB, BSD-3-Clause) run
through `cv2.dnn`; without the model, or with `--classical`, it uses Lanczos +
CLAHE + unsharp masking. Neural output is smoother; classical output is noisier
but strictly faithful to the pixels.

On the reference cover it finds 9 lines (top title, cartouche title, subtitle,
two body lines, the death-date line, "إعداد ...", "باتراك" and the author line)
and rejects the two publisher emblems. Detection runs at a fixed reference
height (620 px) and crops are taken from the full-resolution input, so a large
scan keeps its detail. Bright lettering on dark leather and dark lettering on
light paper are both handled: the line pipeline runs on the white top-hat and
on the black top-hat response and merges the results.

The cover detector runs GrabCut twice, with a rectangle seed and with a compact
centre seed, because dark covers on light backgrounds and light covers on light
backgrounds fail in opposite ways; candidates from both are scored together.
That is what lets the same script handle the white, cream, silver and green
covers in `images/`, not just the dark reference cover.

## Colour

Nothing keys on the cover colour:

- The cover detector works from edges, silhouette and shape, plus a colour
  model only for background separation. Recolouring `test.jpg` to any hue
  (0–160°), to grayscale, or over-saturating it leaves the detected box
  unchanged (IoU 0.99); so does recolouring the background red, blue, green,
  black or white.
- The writing detector runs on both contrast directions (bright lettering on
  dark leather, dark lettering on light paper), so hue is irrelevant. What
  matters is contrast between the ink and the cover; two lines can merge when
  that contrast is very low.

`images/` holds green, black, maroon, white, cream, silver and yellow covers,
and all of them are detected and cropped.

## Tested on

`images/` holds 17 real product photos (dark, light, glossy and angled covers,
some with a second book or a visible spine). `scan_book.py` finds a cover in
all 17 and produces writing lines for all 17 (2–13 lines depending on the
cover). Remaining rough edges are listed under Limitations.


## YOLO11n-OBB cover detector

The heuristic detector is used to auto-label a clean subset of `all_images/`
(500 photos) and a small oriented-bounding-box model is fine-tuned on it.

```bash
# 1. run the detector, keep only "very good" covers, write YOLO-OBB dataset
python3 prepare_obb_dataset.py all_images -o obb_dataset \
    --exclude excluded_reviewed.txt --cache detections.json --val-frac 0.15

# 2. fine-tune yolo11n-obb (pretrained COCO weights, ~10 s/epoch on GPU)
python3 train_obb.py --data obb_dataset/data.yaml --epochs 80 --imgsz 640 --batch 4

# 3. inference on images or a folder (annotated predictions)
python3 predict_obb.py --source images -o out_obb --conf 0.25

# 4. full scan with the model: crop + upscale writing -> final covers
python3 enhance_with_obb.py --source images -o out --conf 0.15
```

`enhance_with_obb.py` is `scan_book.py` with the YOLO-OBB model in place of the
heuristic cover detector: one final enhanced cover per input (flat in `out/`).
`--source` takes a folder or a single file.

What "very good" means (all must hold): detector score >= 0.85, aspect
0.50-0.98, line support >= 0.80, edge support >= 0.88, precision >= 0.90,
recall >= 0.85, corner cos <= 0.18, seam <= 0.50, area 6-88 %, fill >= 0.85,
at least 3 writing lines inside the crop and none clipped.  Of 500 photos 107
passed; a visual pass over all of them rejected 13 more (rows/boxed sets of
spines, an open spread, a wrong face), leaving **94 labelled covers**
(80 train / 14 val). The rejected names are in `excluded_reviewed.txt`.

Dataset layout: `obb_dataset/{images,labels}/{train,val}`, `data.yaml`
(class 0 = `book_cover`), `selected.json` with scores/metrics, `report.csv`
with the keep/drop reason of every one of the 500 images.

Training on the GTX 1050 Ti (2 GB) with torch 2.14.1+cu126: stopped early at
epoch 66, best epoch 36 - val mAP50 **1.00**, mAP50-95 **0.78** (P 0.99,
R 1.00 on 14 val images). Weights: `runs/obb/runs_obb/yolo11n_obb_covers/weights/best.pt`.
Note: the default PyPI torch (cu132) has no kernels for Pascal (sm_61);
install the cu126 build for this GPU.


## CVAT annotation loop

CVAT runs locally from `projects/cvat` (compose, port 8080):
`http://localhost:8080`, user `admin`, password `bookcovers123`.
The project **Book Covers** has one label, `book_cover`, and the task
**Book covers - all_images** holds the 500 photos pre-annotated with the
YOLO-OBB model's predictions (589 boxes, conf >= 0.10) so they can be
corrected by hand.

```bash
# (re)run predictions for a task and import them (do not use --replace unless
# you want to discard the manual corrections already in the task)
python3 cvat_tool.py preannotate --task-id 3 --predictor model --conf 0.10
python3 cvat_tool.py preannotate --task-id 3 --predictor heuristic

# export the corrected boxes as a YOLO-OBB dataset (train/val split)
python3 cvat_tool.py export --task-id 3 -o obb_dataset_cvat

# retrain on the corrected data
python3 train_obb.py --data obb_dataset_cvat/data.yaml --epochs 80 --batch 4 \
    --name yolo11n_obb_covers_v2
```

`cvat_tool.py` uses `cvat-sdk` and talks to CVAT's REST API only, so the same
script works against any CVAT server (`--url/--user/--password`). CVAT exports
the corrected task in the "Ultralytics YOLO Oriented Bounding Boxes 1.0"
format, which `cvat_tool.py export` turns into `images/{train,val}`,
`labels/{train,val}` and `data.yaml` for `train_obb.py`.

## Tuning

`--min-area`, `--min-aspect`, `--min-score`, `--require-gold` cover the common
cases. Everything else lives in `Params` (thresholds and the scoring weights).

- Lower `--min-aspect` (e.g. `0.18`) to also report spines / very oblique books.
  The visible face of an angled book is a spine, which has no reliable straight
  bottom edge, so such crops are rougher.
- `--require-gold` keeps only covers with gold ornamentation — useful when a
  shelf also contains plain western paperbacks.
- `--min-score` is a confidence floor; on the reference cover scores ~0.92,
  while shelf clutter scores 0.5–0.75.

## Limitations

- Covers are assumed to be roughly upright and larger than ~2 % of the frame.
  Tilts beyond ~10° can defeat the valley split (the script then reports
  nothing rather than a merged two-book box), and a cover lying at a steep
  angle is outside the model.
- The background cleanup assumes a light, unsaturated background (shelf, table,
  wall), which is what product-style photos have. A cover that is itself white
  and touches the border can be trimmed.
- A watermark overlaying the cover is reported as part of the cover, since the
  pixels are genuinely there; removing it needs inpainting, not detection.
- Covers standing open show part of the spine inside the detected quad, so the
  crop (and sometimes a line) includes that strip (`chihabkitab_35535_1.jpg`,
  `chihabkitab_35539_1.jpg`).
- `chihabkitab_35543_1.jpg` (light cover, second copy touching it, table merged
  into the mask) and `chihabkitab_35576_1.jpg` (white copy directly behind)
  still bring part of the neighbour into the crop; `chihabkitab_35550_1.jpg`
  shows a row of spines only, there is no front cover to find.
- Large calligraphic titles that are set on a slant can come out as two or
  three fragments instead of one line; the smaller lines are unaffected.
- A cover that nearly fills the frame may be cropped a little tight at the
  top (for example `images/chihabkitab_35555_1.jpg`).
