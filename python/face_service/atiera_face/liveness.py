"""The live-person check on the server, from three frames the browser picked during its own check:

  main  looking at the camera, eyes open (this one is matched and saved as the clock photo)
  blink the moment the eyes were closed
  move  the head turned a little

The browser can be tricked, so the server measures the frames again with the same MediaPipe model:
a printed photo cannot close its eyes, one still picture cannot have two head angles, and all three
frames must show the same person (SFace). A video played on a phone can still pass; a dedicated
anti-spoofing model would be the next step for that.
"""
from __future__ import annotations

from dataclasses import dataclass

import numpy as np

MIN_FACE_SHARE = 0.12      # the face is at least 12% of the frame wide (closer than about 2 m)
SECOND_FACE_SHARE = 0.45   # a second face this big (by area) means two people in front of the camera
OPEN_MAX = 0.55            # main frame: MediaPipe's eye-closed score (0 open .. 1 shut) at most this
BLINK_MIN = 0.45           # blink frame: at least this
BLINK_RISE = 0.20          # and this much more closed than the main frame (narrow eyes start higher)
MIN_TURN = 0.06            # the nose moved 6% of the face width between main and move (the browser asks 10%)
SAME_PERSON = 0.30         # SFace similarity between frames of one clock-in (closed eyes and a turn score lower)


@dataclass
class Face:
    """One face found in a picture: where it is, and the raw detector row the recogniser needs to align it."""
    box: tuple[float, float, float, float]  # x, y, width, height in pixels
    score: float
    row: np.ndarray | None = None

    @property
    def area(self) -> float:
        return self.box[2] * self.box[3]


@dataclass
class FrameFace:
    """The measurements of the one face in a frame."""
    width_share: float
    shut: float           # eye-closed score, 0 (wide open) to 1 (shut)
    nose: float           # nose tip between the sides of the face, 0.5 when looking straight
    embedding: np.ndarray  # SFace face fingerprint, length 1


def pick_face(faces: list[Face], frame_width: int) -> tuple[Face | None, str | None]:
    """The one person in front of the camera, or the problem code (see verify.MESSAGES)."""
    if not faces:
        return None, "no_face"
    faces = sorted(faces, key=lambda f: f.area, reverse=True)
    if len(faces) > 1 and faces[1].area >= SECOND_FACE_SHARE * faces[0].area:
        return None, "many_faces"
    if faces[0].box[2] / frame_width < MIN_FACE_SHARE:
        return None, "too_far"
    return faces[0], None


def similarity(a: np.ndarray, b: np.ndarray) -> float:
    return float(np.dot(a, b))


def check_live(main: FrameFace, blink: FrameFace, move: FrameFace) -> tuple[str | None, dict]:
    """None when the three frames look like one live person, else the problem code. Also the readings."""
    readings = {
        "main_eyes_closed": round(main.shut * 100),
        "blink_eyes_closed": round(blink.shut * 100),
        "turn": round(abs(move.nose - main.nose), 3),
        "same_blink": round(similarity(main.embedding, blink.embedding), 3),
        "same_move": round(similarity(main.embedding, move.embedding), 3),
    }
    if main.shut > OPEN_MAX:
        return "eyes_closed", readings
    if blink.shut < BLINK_MIN or blink.shut - main.shut < BLINK_RISE:
        return "no_blink", readings
    if readings["turn"] < MIN_TURN:
        return "no_turn", readings
    if min(readings["same_blink"], readings["same_move"]) < SAME_PERSON:
        return "different_person", readings
    return None, readings
