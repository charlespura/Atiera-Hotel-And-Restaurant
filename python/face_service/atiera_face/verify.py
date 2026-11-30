"""One clock-in check: three camera frames in, the matched employee (or the reason for refusing) out.

Everything runs on this computer, in well under a second, and no picture leaves it:
  1 find the one face in each frame (YuNet)
  2 measure the eyes and the head (MediaPipe) and make a face fingerprint (SFace) for each frame
  3 live check: eyes open, then closed, head turned, and the same person in all three frames
  4 compare the main frame's fingerprint with every employee's at once; the best one must be close enough
    and clearly better than the next person
"""
from __future__ import annotations

import logging
import time

from .images import ImageProblem, decode_frame, read_image
from .liveness import check_live, pick_face
from .references import ReferenceFaces

log = logging.getLogger("atiera_face.verify")

FRAMES = ("main", "blink", "move")
CLEAR_GAP = 0.05  # the best match must beat a different second person by this much

# Shown on the clock-in page (and spoken), so in plain words.
MESSAGES = {
    "bad_frame": "The camera picture could not be read. Please try again.",
    "same_photo": "Live check failed. Please blink and move your head naturally.",
    "no_face": "No face found. Look at the camera and try again.",
    "many_faces": "Only one person at a time, please.",
    "too_far": "Please come closer to the camera.",
    "eyes_closed": "Keep your eyes open while looking at the camera.",
    "no_blink": "We did not see a blink. Blink once and try again.",
    "no_turn": "Turn your head a little to the side and try again.",
    "different_person": "Live check failed: the pictures do not look like the same person.",
    "not_recognized": "Face not recognized! Please try again.",
    "not_sure": "Face not recognized clearly. Please try again in better light.",
    "no_enrolled": "No employees with reference photos are set up yet.",
    "engine_error": "The face check failed on the server. Please try again.",
}


def refuse(code: str, started: float, **extra) -> dict:
    return {"ok": False, "code": code, "message": MESSAGES[code],
            "ms": round((time.monotonic() - started) * 1000), **extra}


def verify_frames(frames: dict[str, str], engine, references: ReferenceFaces, threshold: float) -> dict:
    started = time.monotonic()
    try:
        raw = {name: decode_frame(frames.get(name, "")) for name in FRAMES}
        images = [read_image(raw[name]) for name in FRAMES]
    except ImageProblem:
        return refuse("bad_frame", started)
    if len({raw[name] for name in FRAMES}) < len(FRAMES):
        return refuse("same_photo", started)

    ids, table = references.matrix()
    if not ids:
        return refuse("no_enrolled", started)

    try:
        measured = []
        for image in images:
            face, problem = pick_face(engine.detect(image), image.shape[1])
            if problem:
                return refuse(problem, started)
            reading = engine.measure(image, face)
            if reading is None:
                return refuse("no_face", started)
            measured.append(reading)
    except Exception:
        log.exception("Face engine failed")
        return refuse("engine_error", started)

    main, blink, move = measured
    problem, readings = check_live(main, blink, move)
    if problem:
        return refuse(problem, started, readings=readings)

    scores = table @ main.embedding
    ranked = scores.argsort()[::-1]
    best = float(scores[ranked[0]])
    readings["best"] = round(best, 3)
    if best < threshold:
        return refuse("not_recognized", started, readings=readings)
    if len(ranked) > 1:
        second = float(scores[ranked[1]])
        readings["second"] = round(second, 3)
        if second >= threshold and best - second < CLEAR_GAP:
            return refuse("not_sure", started, readings=readings)

    user_id = ids[ranked[0]]
    result = {
        "ok": True,
        "user_id": user_id,
        "confidence": round(best * 100, 1),     # similarity in percent, as shown in the audit trail
        "needed": round(threshold * 100, 1),
        "readings": readings,
        "ms": round((time.monotonic() - started) * 1000),
    }
    log.info("Matched %s (similarity %.3f, needed %.2f) in %d ms", user_id, best, threshold, result["ms"])
    return result
