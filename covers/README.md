# Cover matcher and normalizer

Internal OpenCV service that finds a candidate book cover inside a Telegram
photo and normalizes imported covers' brightness. The Telegram post often
shows several books at an angle, while the candidate image from a store may
include the cover plus neighbouring spines.

## Algorithm

1. Decode both images as grayscale (so the same cover with differently
   coloured sections still matches), apply CLAHE and detect up to 4000 SIFT
   keypoints (RootSIFT descriptors). All photos of a Telegram post are
   accepted and tried in order until a candidate finds a match.
2. Match each candidate's descriptors against the photo with a FLANN k-NN
   matcher and Lowe's ratio test (0.75).
3. Fit a RANSAC homography (5 px reprojection threshold) and keep the inliers.
   A candidate is accepted only when it has at least 10 inliers, at least 20%
   inlier ratio, a convex plausible projection and a sensible area inside the
   photo. This handles scale, rotation, perspective, blur, partial occlusion
   and extra books in either image.
4. Rank accepted candidates by inlier count and a grayscale correlation of
   the matched region.

## Cover normalization

`POST /normalize` takes a base64 cover image and returns the normalized image:

1. A smooth illumination field is estimated on a downscaled LAB luminance
   channel and removed proportionally, so dark corners/sides get the same
   brightness as the rest of the cover.
2. Robust 2nd/98th percentile levels stretch the cover's brightness range to a
   consistent black/white target, and a midtone gamma lift brings dark covers
   up to the same perceived brightness while keeping black and white anchored.
3. A mild LAB chroma lift, scaled with the luminance boost, keeps gold/red
   details vivid instead of washing them out. JPEG output keeps 92% quality;
   transparent images are written as PNG.
### Optional palette reconstruction (`reconstruct_palette: true`)

4. Covers detected as limited-colour graphics (4-colour Lab coverage ≥ 90% and
   low colour entropy on a smoothed thumbnail) are rebuilt: clusters are
   checked for the huge connected background areas, close background colours
   are merged into one colour that keeps the original hue and only shifts
   luminance when text contrast is too low (neutral grey backgrounds are
   deepened to near-black behind light text; coloured backgrounds are kept
   rich), foreground colours are pushed 1.5x away from the background
   luminance and chroma-boosted so text stays clearly visible; same-hue
   foreground shades are merged into one clean text colour per ink (e.g. one
   gold for all lettering/ornaments, separate accent colours preserved);
   each ink group's representative colour is the most chromatic interior
   cluster (pixels furthest from the background) so highlights and
   anti-aliased blends don't wash the gold out to cream or peach. Isolated small foreground specks far from text/ornament cores are
   absorbed into the background, and anti-aliased palette blending renders
   them up to 2x capped at 1600px.

The API calls this during Telegram import confirmation when
`COVER_NORMALIZE_ENABLED=true` (on by default) through `HttpCoverNormalizer`.
Brightness/illumination normalization runs by default; palette/background/text
reconstruction and noise cleanup are opt-in by sending
`"reconstruct_palette": true`, controlled by `COVER_RECONSTRUCT_ENABLED`
(false by default). The original cover is kept if disabled or the service is
unavailable. Existing imported covers can be normalized with
`./bin/php artisan covers:normalize --source=telegram` in the API.

## Run

```bash
docker build -t bayt-al-hikmah-covers .
docker run --rm --network host \
  -e COVER_MATCHER_TOKEN=dev-token \
  bayt-al-hikmah-covers
```

```bash
curl http://127.0.0.1:8092/healthz

curl -X POST http://127.0.0.1:8092/match \
  -H 'Authorization: Bearer dev-token' \
  -H 'Content-Type: application/json' \
  -d '{"photo":"<base64>","candidates":[{"id":"almohadith:123","image":"<base64>"}]}'

curl -X POST http://127.0.0.1:8092/normalize \
  -H 'Authorization: Bearer dev-token' \
  -H 'Content-Type: application/json' \
  -d '{"image":"<base64>"}'
```

`GET /healthz` is unauthenticated; `/match` requires the bearer token. For local
development, `docker compose -f compose.dev.yml up` binds `127.0.0.1:8092`,
which the API dev container reaches over host networking.

Thresholds can be overridden with `COVER_MATCHER_MIN_INLIERS`,
`COVER_MATCHER_MIN_INLIER_RATIO`, `COVER_MATCHER_TARGET_MAX_DIM`,
`COVER_MATCHER_MAX_IMAGE_BYTES` and the other `COVER_MATCHER_*` variables in
`app.py`.
