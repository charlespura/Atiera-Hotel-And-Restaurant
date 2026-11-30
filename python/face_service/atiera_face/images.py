"""Reading the camera frames and the reference photos into OpenCV images (BGR numpy arrays)."""
from __future__ import annotations

import base64
import binascii
from pathlib import Path

import cv2
import numpy as np

MAX_FRAME_BYTES = 1_500_000      # a 640x480 camera JPEG is about 60-120 KB
MAX_PHOTO_BYTES = 25_000_000     # reference photos from a phone can be large
REFERENCE_SIDE = 1280            # reference photos are shrunk to this before looking for the face


class ImageProblem(ValueError):
    """A frame or photo that cannot be used. The message is safe to show."""


def decode_frame(value: str) -> bytes:
    """A data URL (data:image/jpeg;base64,...) or bare base64 from the browser, as bytes."""
    if not isinstance(value, str) or not value:
        raise ImageProblem("missing")
    if value.startswith("data:"):
        header, _, value = value.partition(",")
        if ";base64" not in header or not header[5:].startswith("image/"):
            raise ImageProblem("not an image")
    if len(value) > MAX_FRAME_BYTES * 4 // 3 + 4:
        raise ImageProblem("too large")
    try:
        return base64.b64decode(value, validate=True)
    except (binascii.Error, ValueError):
        raise ImageProblem("not base64") from None


def read_image(data: bytes) -> np.ndarray:
    """JPEG, PNG or WebP bytes as a BGR image, turned upright from the phone's EXIF orientation."""
    if not data or len(data) > MAX_PHOTO_BYTES:
        raise ImageProblem("missing or too large")
    image = cv2.imdecode(np.frombuffer(data, np.uint8), cv2.IMREAD_COLOR)
    if image is None:
        raise ImageProblem("not a readable image")
    height, width = image.shape[:2]
    if width < 160 or height < 120:
        raise ImageProblem("too small")
    return image


def read_reference(path: Path) -> np.ndarray:
    """A reference photo from Create User / Profile, shrunk so the face search stays quick."""
    image = read_image(path.read_bytes())
    height, width = image.shape[:2]
    scale = REFERENCE_SIDE / max(height, width)
    if scale < 1:
        image = cv2.resize(image, (round(width * scale), round(height * scale)), interpolation=cv2.INTER_AREA)
    return image
