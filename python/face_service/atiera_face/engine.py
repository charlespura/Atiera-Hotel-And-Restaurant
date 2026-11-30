"""The face models, all running on this computer (no cloud service, no API key):

  detect(image)             faces in a picture (OpenCV YuNet)
  fingerprint(image, face)  the face as 128 numbers; two photos of one person give similar numbers (OpenCV SFace)
  measure(image, face)      fingerprint + how closed the eyes are + which way the head points (MediaPipe)

The models are not thread-safe, so one lock covers them; a check takes well under a second.
"""
from __future__ import annotations

import threading
from pathlib import Path

import cv2
import numpy as np

from .liveness import Face, FrameFace
from .models import LANDMARKER, SFACE, YUNET

NOSE_TIP, FACE_LEFT, FACE_RIGHT = 1, 234, 454  # MediaPipe face mesh points, as in face-clock-python.js


class LocalEngine:
    model_id = "yunet-2023mar+sface-2021dec"

    def __init__(self, models_dir: Path):
        from mediapipe.tasks.python import BaseOptions, vision

        self._lock = threading.Lock()
        self._detector = cv2.FaceDetectorYN.create(str(models_dir / YUNET), "", (320, 320), 0.7, 0.3, 20)
        self._recognizer = cv2.FaceRecognizerSF.create(str(models_dir / SFACE), "")
        self._landmarker = vision.FaceLandmarker.create_from_options(vision.FaceLandmarkerOptions(
            base_options=BaseOptions(model_asset_path=str(models_dir / LANDMARKER)),
            running_mode=vision.RunningMode.IMAGE,
            num_faces=1,
            output_face_blendshapes=True,  # the eyeBlinkLeft / eyeBlinkRight scores
        ))

    def detect(self, image: np.ndarray) -> list[Face]:
        height, width = image.shape[:2]
        with self._lock:
            self._detector.setInputSize((width, height))
            _, rows = self._detector.detect(image)
        if rows is None:
            return []
        return [Face(box=tuple(float(v) for v in row[:4]), score=float(row[14]), row=row.copy()) for row in rows]

    def fingerprint(self, image: np.ndarray, face: Face) -> np.ndarray:
        with self._lock:
            aligned = self._recognizer.alignCrop(image, face.row)
            feature = self._recognizer.feature(aligned).flatten().astype(np.float32)
        return feature / (float(np.linalg.norm(feature)) or 1.0)

    def measure(self, image: np.ndarray, face: Face) -> FrameFace | None:
        """MediaPipe looks only at the area around the face YuNet found, so both describe the same person."""
        import mediapipe as mp

        height, width = image.shape[:2]
        x, y, w, h = face.box
        pad = 0.6
        left, top = max(0, int(x - pad * w)), max(0, int(y - pad * h))
        right, bottom = min(width, int(x + w + pad * w)), min(height, int(y + h + pad * h))
        if right - left < 32 or bottom - top < 32:
            return None
        crop = cv2.cvtColor(image[top:bottom, left:right], cv2.COLOR_BGR2RGB)
        picture = mp.Image(image_format=mp.ImageFormat.SRGB, data=np.ascontiguousarray(crop))
        with self._lock:
            result = self._landmarker.detect(picture)
        if not result.face_landmarks or not result.face_blendshapes:
            return None

        points = result.face_landmarks[0]
        scores = {c.category_name: c.score for c in result.face_blendshapes[0]}
        if "eyeBlinkLeft" not in scores or "eyeBlinkRight" not in scores:
            return None
        span = (points[FACE_RIGHT].x - points[FACE_LEFT].x) or 1e-6
        return FrameFace(
            width_share=w / width,
            shut=(scores["eyeBlinkLeft"] + scores["eyeBlinkRight"]) / 2,
            nose=(points[NOSE_TIP].x - points[FACE_LEFT].x) / span,
            embedding=self.fingerprint(image, face),
        )
