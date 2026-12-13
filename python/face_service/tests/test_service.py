"""Face service checks. A fake engine stands in for the models, so these run anywhere in a second;
RealEngineTest also runs the real models on the staff reference photos when both are on this computer.

Run from python/face_service:  .venv/bin/python -m unittest discover -s tests -t .
"""
from __future__ import annotations

import base64
import os
import tempfile
import time
import unittest
from pathlib import Path

import cv2
import numpy as np
from fastapi.testclient import TestClient

from atiera_face.images import ImageProblem, decode_frame, read_image, read_reference
from atiera_face.liveness import Face, FrameFace, check_live, pick_face
from atiera_face.references import ReferenceFaces
from atiera_face.server import create_app
from atiera_face.settings import Settings, load_settings, read_env_file
from atiera_face.verify import verify_frames

SERVICE = Path(__file__).resolve().parent.parent
PROJECT = SERVICE.parent.parent


def unit(*parts) -> np.ndarray:
    vector = np.zeros(128, np.float32)
    for index, value in parts:
        vector[index] = value
    return vector / np.linalg.norm(vector)


ANA = unit((0, 1.0))
BEN = unit((1, 1.0))
ANA_TODAY = unit((0, 1.0), (5, 0.6))   # Ana on the webcam: similar to her photo (about 0.86), not equal


def png(blue: int, size=(640, 480)) -> bytes:
    """A plain picture; the fake engine tells pictures apart by their blue value."""
    picture = np.full((size[1], size[0], 3), (blue, 120, 160), np.uint8)
    return cv2.imencode(".png", picture)[1].tobytes()


def data_url(raw: bytes) -> str:
    return "data:image/png;base64," + base64.b64encode(raw).decode()


class FakeEngine:
    model_id = "fake-1"

    def __init__(self):
        self.photos: dict[int, np.ndarray | None] = {}  # reference photo blue value -> fingerprint (None: no face)
        self.frames: dict[int, dict] = {}               # camera frame blue value -> readings
        self.log: list[str] = []
        self.fail = False

    @staticmethod
    def key(image) -> int:
        return int(image[0, 0, 0])

    def detect(self, image):
        self.log.append("detect")
        if self.fail:
            raise RuntimeError("model crashed")
        key = self.key(image)
        if key in self.photos:
            return [] if self.photos[key] is None else [Face((10, 10, 200, 200), 0.9)]
        return [Face((50, 50, w, w), 0.9) for w in self.frames[key].get("faces", [200])]

    def fingerprint(self, image, face):
        return self.photos[self.key(image)]

    def measure(self, image, face):
        spec = self.frames[self.key(image)]
        return FrameFace(face.box[2] / image.shape[1], spec["shut"], spec["nose"], spec["emb"])


class Workspace:
    """A temporary reference photo folder, state file and fake engine."""

    def __init__(self):
        self.directory = tempfile.TemporaryDirectory()
        self.root = Path(self.directory.name) / "reference_image"
        self.root.mkdir()
        self.state = Path(self.directory.name) / "data" / "state.json"
        self.engine = FakeEngine()

    def photo(self, name: str, blue: int, fingerprint) -> Path:
        path = self.root / name
        path.write_bytes(png(blue, (400, 400)))
        self.engine.photos[blue] = fingerprint
        return path

    def references(self) -> ReferenceFaces:
        return ReferenceFaces(self.engine, self.root, self.state)

    def frames(self, main=None, blink=None, move=None) -> dict[str, str]:
        """Three camera frames of Ana doing it right, unless a step is changed."""
        specs = {"main": {"shut": 0.10, "nose": 0.50, "emb": ANA_TODAY}, "blink": {"shut": 0.85, "nose": 0.51, "emb": ANA_TODAY},
                 "move": {"shut": 0.12, "nose": 0.62, "emb": ANA_TODAY}}
        for name, change in (("main", main), ("blink", blink), ("move", move)):
            specs[name].update(change or {})
        sent = {}
        for blue, name in zip((201, 202, 203), ("main", "blink", "move")):
            self.engine.frames[blue] = specs[name]
            sent[name] = data_url(png(blue))
        return sent

    def close(self):
        self.directory.cleanup()


class SettingsTest(unittest.TestCase):
    def test_reads_the_env_file_like_php(self):
        with tempfile.TemporaryDirectory() as directory:
            env = Path(directory) / ".env"
            env.write_text('# comment\nFACE_SERVICE_TOKEN="abc"\nexport FACE_MATCH_THRESHOLD=0.45 # note\nFACE_SERVICE_PORT=5009\nEMPTY=\n')
            self.assertEqual(read_env_file(env), {"FACE_SERVICE_TOKEN": "abc", "FACE_MATCH_THRESHOLD": "0.45", "FACE_SERVICE_PORT": "5009", "EMPTY": ""})
            saved = {key: os.environ.pop(key, None) for key in ("FACE_SERVICE_PORT", "FACE_MATCH_THRESHOLD")}
            try:
                settings = load_settings(env)
            finally:
                os.environ.update({k: v for k, v in saved.items() if v is not None})
            self.assertEqual((settings.port, settings.match_threshold, settings.host), (5009, 0.45, "127.0.0.1"))
            self.assertTrue(any("FACE_SERVICE_TOKEN" in p for p in settings.problems()), "a short token is refused")

    def test_only_this_computer_may_reach_the_service(self):
        settings = load_settings(Path("/nonexistent/.env"))
        self.assertIn("127.0.0.1", "".join(Settings(**{**settings.__dict__, "host": "0.0.0.0"}).problems()))
        self.assertIn("FACE_MATCH_THRESHOLD", "".join(Settings(**{**settings.__dict__, "match_threshold": 0.05}).problems()))


class ImagesTest(unittest.TestCase):
    def test_frames_are_decoded_and_checked(self):
        raw = png(10)
        self.assertEqual(decode_frame(data_url(raw)), raw)
        for bad in ("", "data:text/html;base64,PGI+", "data:image/png;base64,***"):
            with self.assertRaises(ImageProblem):
                decode_frame(bad)
        with self.assertRaises(ImageProblem):
            read_image(png(10, (100, 80)))
        with self.assertRaises(ImageProblem):
            read_image(b"GIF89a not really")
        self.assertEqual(read_image(raw).shape, (480, 640, 3))

    def test_big_reference_photos_are_shrunk(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "big.png"
            path.write_bytes(png(10, (3000, 2000)))
            self.assertEqual(read_reference(path).shape[:2], (853, 1280))


class LivenessTest(unittest.TestCase):
    def face(self, **values) -> FrameFace:
        base = dict(width_share=0.3, shut=0.1, nose=0.5, embedding=ANA_TODAY)
        return FrameFace(**{**base, **values})

    def test_a_blink_and_a_turn_pass(self):
        problem, readings = check_live(self.face(), self.face(shut=0.8), self.face(nose=0.6))
        self.assertIsNone(problem)
        self.assertEqual(readings["blink_eyes_closed"], 80)

    def test_narrow_eyes_that_look_half_closed_still_pass(self):
        problem, _ = check_live(self.face(shut=0.40), self.face(shut=0.70), self.face(shut=0.40, nose=0.43))
        self.assertIsNone(problem)

    def test_a_still_photo_or_a_photo_swap_fails(self):
        self.assertEqual(check_live(self.face(), self.face(shut=0.2), self.face(nose=0.6))[0], "no_blink")
        self.assertEqual(check_live(self.face(), self.face(shut=0.8), self.face(nose=0.52))[0], "no_turn")
        self.assertEqual(check_live(self.face(shut=0.7), self.face(shut=0.95), self.face(nose=0.6))[0], "eyes_closed")
        self.assertEqual(check_live(self.face(), self.face(shut=0.8, embedding=BEN), self.face(nose=0.6))[0], "different_person")

    def test_the_one_person_in_front_of_the_camera(self):
        self.assertEqual(pick_face([], 640), (None, "no_face"))
        self.assertEqual(pick_face([Face((0, 0, 200, 200), 0.9), Face((300, 0, 150, 150), 0.9)], 640)[1], "many_faces")
        self.assertEqual(pick_face([Face((0, 0, 50, 50), 0.9)], 640)[1], "too_far")
        face, problem = pick_face([Face((0, 0, 60, 60), 0.9), Face((300, 0, 200, 200), 0.9)], 640)
        self.assertIsNone(problem, "a small face far behind is ignored")
        self.assertEqual(face.box[2], 200)


class ReferenceFacesTest(unittest.TestCase):
    def setUp(self):
        self.work = Workspace()

    def tearDown(self):
        self.work.close()

    def test_each_photo_is_read_once_and_remembered(self):
        users = [{"user_id": "ana", "path": str(self.work.photo("ana.png", 11, ANA))},
                 {"user_id": "ben", "path": str(self.work.photo("ben.png", 12, BEN))}]
        references = self.work.references()
        self.assertEqual(references.sync(users)["enrolled"], 2)
        self.assertEqual(self.work.engine.log.count("detect"), 2)
        references.sync(users)
        self.assertEqual(self.work.engine.log.count("detect"), 2, "nothing changed: nothing read again")
        reloaded = self.work.references()
        self.assertEqual(reloaded.count(), 2, "the state file survives a restart")
        ids, table = reloaded.matrix()
        self.assertEqual(ids, ["ana", "ben"])
        self.assertAlmostEqual(float(table[0] @ ANA), 1.0, places=5)

    def test_changed_removed_and_faceless_photos(self):
        ana = self.work.photo("ana.png", 11, ANA)
        ben = self.work.photo("ben.png", 12, BEN)
        references = self.work.references()
        references.sync([{"user_id": "ana", "path": str(ana)}, {"user_id": "ben", "path": str(ben)}])

        ana.write_bytes(png(13, (400, 400)))
        self.work.engine.photos[13] = None
        os.utime(ana, (time.time() + 5, time.time() + 5))
        status = references.sync([{"user_id": "ana", "path": str(ana)}])
        self.assertEqual(status["enrolled"], 0)
        self.assertEqual(status["problems"], [{"user_id": "ana", "problem": "no face found in the reference photo"}])
        self.assertEqual(references.matrix()[0], [], "ben was removed from the users list")

    def test_another_model_reads_every_photo_again(self):
        users = [{"user_id": "ana", "path": str(self.work.photo("ana.png", 11, ANA))}]
        self.work.references().sync(users)
        self.work.engine.model_id = "fake-2"
        self.assertEqual(self.work.references().count(), 0, "fingerprints of another model are not compared")

    def test_another_spelling_of_the_same_folder_is_accepted(self):
        photo = self.work.photo("ana.png", 11, ANA)
        other_case = Path(str(photo).replace("reference_image", "Reference_Image"))
        if not other_case.exists():
            self.skipTest("this file system tells capitals apart (Linux)")
        self.assertEqual(self.work.references().sync([{"user_id": "ana", "path": str(other_case)}])["enrolled"], 1,
                         "localhost/atierahotelandrestaurant/ sends lowercase paths on macOS")

    def test_photos_outside_the_reference_folder_are_never_read(self):
        outside = Path(self.work.directory.name) / "secret.png"
        outside.write_bytes(png(14))
        status = self.work.references().sync([
            {"user_id": "x", "path": str(self.work.root / ".." / "secret.png")},
            {"user_id": "y", "path": "/etc/passwd"},
            {"user_id": "z", "path": str(self.work.root / "gone.png")},
        ])
        self.assertEqual(self.work.engine.log.count("detect"), 0)
        self.assertEqual(sorted((p["user_id"], p["problem"]) for p in status["problems"]),
                         [("x", "photo is outside the reference photo folder"), ("y", "photo is outside the reference photo folder"),
                          ("z", "photo file is missing")])


class VerifyTest(unittest.TestCase):
    def setUp(self):
        self.work = Workspace()
        self.references = self.work.references()
        self.references.sync([{"user_id": "ana", "path": str(self.work.photo("ana.png", 11, ANA))},
                              {"user_id": "ben", "path": str(self.work.photo("ben.png", 12, BEN))}])

    def tearDown(self):
        self.work.close()

    def verify(self, sent):
        return verify_frames(sent, self.work.engine, self.references, 0.40)

    def test_a_live_known_face_is_matched(self):
        result = self.verify(self.work.frames())
        self.assertTrue(result["ok"], result)
        self.assertEqual(result["user_id"], "ana")
        self.assertEqual(result["confidence"], 85.7)

    def test_spoofs_and_strangers_are_refused(self):
        self.assertEqual(self.verify(self.work.frames(blink={"shut": 0.15}))["code"], "no_blink")
        self.assertEqual(self.verify(self.work.frames(move={"nose": 0.52}))["code"], "no_turn")
        self.assertEqual(self.verify(self.work.frames(blink={"emb": BEN}))["code"], "different_person")
        self.assertEqual(self.verify(self.work.frames(main={"faces": [200, 180]}))["code"], "many_faces")
        stranger = unit((7, 1.0))
        refused = self.verify(self.work.frames(main={"emb": stranger}, blink={"emb": stranger}, move={"emb": stranger}))
        self.assertEqual(refused["code"], "not_recognized")
        self.assertEqual(refused["readings"]["best"], 0.0)

        same = data_url(png(201))
        self.work.engine.frames[201] = {"shut": 0.1, "nose": 0.5, "emb": ANA_TODAY}
        self.assertEqual(self.verify({"main": same, "blink": same, "move": same})["code"], "same_photo")
        self.assertEqual(self.verify({"main": "x"})["code"], "bad_frame")

    def test_two_look_alikes_are_not_guessed(self):
        between = unit((0, 1.0), (1, 0.97))
        result = self.verify(self.work.frames(main={"emb": between}, blink={"emb": between}, move={"emb": between}))
        self.assertEqual(result["code"], "not_sure")

    def test_no_photos_and_a_crashing_model(self):
        self.work.engine.fail = True
        self.assertEqual(self.verify(self.work.frames())["code"], "engine_error")
        self.references.faces = {}
        self.assertEqual(self.verify(self.work.frames())["code"], "no_enrolled")


class ServerTest(unittest.TestCase):
    def test_every_endpoint_needs_the_token(self):
        work = Workspace()
        try:
            settings = Settings(token="t" * 32, host="127.0.0.1", port=5001, match_threshold=0.40,
                                reference_root=work.root, state_file=work.state, models_dir=work.root)
            http = TestClient(create_app(settings, work.engine, work.references()))
            self.assertEqual(http.get("/health").status_code, 401)
            self.assertEqual(http.get("/health", headers={"X-Face-Token": "wrong"}).status_code, 401)
            self.assertEqual(http.post("/verify", json={"frames": {}}).status_code, 401)
            good = {"X-Face-Token": "t" * 32}
            self.assertEqual(http.get("/health", headers=good).json()["engine"], "fake-1")
            photo = work.photo("ana.png", 11, ANA)
            users = [{"user_id": "ana", "path": str(photo)}]
            self.assertEqual(http.post("/faces/sync", headers=good, json={"users": users}).json()["faces"]["enrolled"], 1)
            self.assertEqual(http.post("/faces/sync", headers=good, json={"users": [{"user_id": "bad id!", "path": "x"}]}).status_code, 422)
            answer = http.post("/verify", headers=good, json={"frames": work.frames(), "users": users}).json()
            self.assertEqual((answer["ok"], answer["user_id"]), (True, "ana"))
        finally:
            work.close()


class RealEngineTest(unittest.TestCase):
    """The real models on the staff reference photos (skipped when either is missing, as in CI)."""

    def test_the_models_tell_the_staff_apart(self):
        models = SERVICE / "models"
        photos = sorted(p for p in (PROJECT / "storage/private/hr/faces").glob("*.*") if p.suffix.lower() in (".jpg", ".jpeg", ".png"))[:6]
        try:
            from atiera_face.engine import LocalEngine
            from atiera_face.models import missing
        except ImportError as error:
            self.skipTest(f"mediapipe is not installed ({error})")
        if missing(models) or len(photos) < 2:
            self.skipTest("models not downloaded yet or no reference photos")
        engine = LocalEngine(models)
        prints = []
        for path in photos:
            image = read_reference(path)
            face, problem = pick_face(engine.detect(image), image.shape[1])
            if face is None:
                continue
            first = engine.fingerprint(image, face)
            self.assertAlmostEqual(float(first @ engine.fingerprint(image, face)), 1.0, places=4, msg="same photo, same numbers")
            reading = engine.measure(image, face)
            self.assertIsNotNone(reading, f"MediaPipe finds the face in {path.name}")
            self.assertTrue(0 <= reading.shut <= 1)
            prints.append((path.name, first))
        self.assertGreaterEqual(len(prints), 2, "faces found in the reference photos")
