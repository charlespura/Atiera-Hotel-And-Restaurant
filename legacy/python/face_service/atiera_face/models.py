"""Files downloaded once (not in git) and checked by SHA-256:

MODELS, into python/face_service/models, for this service:
  YuNet      finds faces (OpenCV Zoo, MIT licence, 0.2 MB)
  SFace      turns a face into 128 numbers to compare people (OpenCV Zoo, Apache 2.0, 37 MB)
  MediaPipe  Face Landmarker: eye-closed scores and face points for the live check (Google, Apache 2.0, 3.6 MB)

BROWSER_FILES, into public/assets/vendor/mediapipe, for the clock-in page (clockin-python.php), so the browser
loads MediaPipe from this computer instead of about 14 MB from the internet every time the cache is empty
(MediaPipe Tasks Vision 0.10.14, Apache 2.0; the page uses the CDN copy while these are missing).
"""
from __future__ import annotations

import hashlib
import os
import shutil
import urllib.request
from pathlib import Path
from typing import Callable

YUNET = "face_detection_yunet_2023mar.onnx"
SFACE = "face_recognition_sface_2021dec.onnx"
LANDMARKER = "face_landmarker.task"

MODELS = {
    YUNET: ("8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4", [
        "https://huggingface.co/opencv/face_detection_yunet/resolve/main/face_detection_yunet_2023mar.onnx",
        "https://github.com/opencv/opencv_zoo/raw/main/models/face_detection_yunet/face_detection_yunet_2023mar.onnx",
    ]),
    SFACE: ("0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79", [
        "https://huggingface.co/opencv/face_recognition_sface/resolve/main/face_recognition_sface_2021dec.onnx",
        "https://github.com/opencv/opencv_zoo/raw/main/models/face_recognition_sface/face_recognition_sface_2021dec.onnx",
    ]),
    # Google publishes its MD5 (b0e7274907a1644404fef66b28dd6d85); this SHA-256 is of that same file.
    LANDMARKER: ("64184e229b263107bc2b804c6625db1341ff2bb731874b0bcc2fe6544e0bc9ff", [
        "https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task",
    ]),
}


def sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as file:
        for chunk in iter(lambda: file.read(1 << 20), b""):
            digest.update(chunk)
    return digest.hexdigest()


VISION = "https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14"
BROWSER_FILES = {
    # Saved as .js: Apache serves .js as JavaScript, which a browser needs before it runs the module.
    "vision_bundle.js": ("e77f281f9619150d937023c355bae170e9120e3b9e43f1e23a2a7bee07197669", [VISION + "/vision_bundle.mjs"]),
    "wasm/vision_wasm_internal.js": ("9440cf0cc0cea21800e31581ec32aeedcc5fbf9df4509796bbc7d3f99e52ab9c", [VISION + "/wasm/vision_wasm_internal.js"]),
    "wasm/vision_wasm_internal.wasm": ("f82a8e6c05e08a44cc9f9e7ec5f845935bcbb1b1500ebe8c2f4812fb4e2917dc", [VISION + "/wasm/vision_wasm_internal.wasm"]),
    LANDMARKER: MODELS[LANDMARKER],  # the same model file as the service's
}


def missing(folder: Path, files: dict | None = None) -> list[str]:
    return [name for name in (files or MODELS) if not (folder / name).is_file()]


def download(folder: Path, say: Callable[[str], None] = print, files: dict | None = None, copy_from: Path | None = None) -> None:
    """Download every missing file; a file whose SHA-256 does not match is thrown away.
    copy_from: a folder that may already hold some of the files (checked by SHA-256 too)."""
    files = files or MODELS
    for name in missing(folder, files):
        expected, urls = files[name]
        target = folder / name
        target.parent.mkdir(parents=True, exist_ok=True)
        local = copy_from / Path(name).name if copy_from else None
        if local and local.is_file() and sha256(local) == expected:
            shutil.copyfile(local, target)
            continue
        partial = target.with_suffix(target.suffix + ".part")
        for url in urls:
            say(f"Downloading {name} (first run only) from {url.split('/')[2]} ...")
            try:
                with urllib.request.urlopen(url, timeout=60) as response, partial.open("wb") as out:
                    total = int(response.headers.get("Content-Length") or 0)
                    done, shown = 0, -1
                    for chunk in iter(lambda: response.read(1 << 16), b""):
                        out.write(chunk)
                        done += len(chunk)
                        if total and done * 10 // total != shown:
                            shown = done * 10 // total
                            say(f"  {name}: {done * 100 // total}% of {total / 1e6:.1f} MB")
            except OSError as error:
                say(f"  could not download: {error}")
                partial.unlink(missing_ok=True)
                continue
            if sha256(partial) != expected:
                say(f"  {name} does not match its SHA-256 checksum; thrown away")
                partial.unlink(missing_ok=True)
                continue
            os.replace(partial, target)
            break
        else:
            raise RuntimeError(f"{name} could not be downloaded. Check the internet connection and run start.sh again.")
