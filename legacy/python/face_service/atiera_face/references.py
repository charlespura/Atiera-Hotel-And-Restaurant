"""Every employee's reference photo as a face fingerprint (SFace, 128 numbers), made once on this computer.

PHP sends the list of reference photos (user_id + file path, users.reference_image). New or changed photos
are read again; removed ones are forgotten. The fingerprints are saved in data/reference_faces.json, so a
restart does not read every photo again. Photos are only read from storage/private/hr/faces (private, not under public/).
"""
from __future__ import annotations

import json
import logging
import os
import threading
import time
from datetime import datetime, timezone
from pathlib import Path

import numpy as np

from .images import ImageProblem, read_reference
from .liveness import pick_face

log = logging.getLogger("atiera_face.references")

PHOTO_TYPES = {".jpg", ".jpeg", ".png", ".webp"}


class ReferenceFaces:
    def __init__(self, engine, reference_root: Path, state_file: Path, read=read_reference):
        self.engine = engine
        self.reference_root = reference_root.resolve()
        self.state_file = state_file
        self.read = read
        self._lock = threading.Lock()
        self._last_sync: float | None = None
        self.faces = self._load()

    # --- saved state ----------------------------------------------------------------------------------

    def _load(self) -> dict[str, dict]:
        try:
            state = json.loads(self.state_file.read_text(encoding="utf-8"))
            # Fingerprints from another model cannot be compared: read every photo again then.
            if state.get("version") == 3 and state.get("model") == self.engine.model_id:
                return state.get("faces") or {}
        except (OSError, ValueError):
            pass
        return {}

    def _save(self) -> None:
        self.state_file.parent.mkdir(parents=True, exist_ok=True)
        temporary = self.state_file.with_suffix(".tmp")
        temporary.write_text(json.dumps({"version": 3, "model": self.engine.model_id, "faces": self.faces}), encoding="utf-8")
        os.replace(temporary, self.state_file)

    # --- what PHP asked for -----------------------------------------------------------------------------

    def _photo(self, path: str) -> tuple[Path | None, str | None]:
        """The real file inside the reference photo folder (storage/private/hr/faces), or the reason it cannot be used."""
        try:
            file = Path(path).resolve(strict=True)
            # The same folder on disk, not the same spelling: macOS ignores capitals, so the site opened as
            # localhost/atierahotelandrestaurant/ sends ".../atierahotelandrestaurant/public/..." paths.
            inside = file.is_file() and os.path.samefile(file.parent, self.reference_root)
        except (OSError, RuntimeError):
            return None, "photo file is missing"
        if not inside:
            return None, "photo is outside the reference photo folder"
        if file.suffix.lower() not in PHOTO_TYPES:
            return None, "photo must be JPG, PNG or WebP"
        return file, None

    def _fingerprint(self, file: Path) -> tuple[list[float] | None, str | None]:
        try:
            image = self.read(file)
        except (ImageProblem, OSError) as error:
            return None, f"photo cannot be read ({error})"
        face, problem = pick_face(self.engine.detect(image), image.shape[1])
        if face is None:
            if problem == "many_faces":
                # A group photo: use the biggest face, as Create User does.
                face = max(self.engine.detect(image), key=lambda f: f.area)
            else:
                return None, "no face found in the reference photo" if problem == "no_face" else "the face in the photo is too small"
        return [round(float(x), 6) for x in self.engine.fingerprint(image, face)], None

    def sync(self, users: list[dict]) -> dict:
        """Make the saved fingerprints equal to the users table. Only new or changed photos are read."""
        with self._lock:
            wanted: dict[str, dict] = {}
            for user in users:
                user_id = str(user.get("user_id", ""))
                file, problem = self._photo(str(user.get("path", "")))
                stat = file.stat() if file else None
                wanted[user_id] = {"file": file, "problem": problem, "photo": Path(str(user.get("path", ""))).name,
                                   "mtime": stat.st_mtime if stat else 0, "size": stat.st_size if stat else 0}

            changed = False
            for user_id in [uid for uid in self.faces if uid not in wanted]:
                del self.faces[user_id]
                changed = True
            read = 0
            for user_id, photo in wanted.items():
                saved = self.faces.get(user_id) or {}
                if (saved.get("photo"), saved.get("mtime"), saved.get("size")) == (photo["photo"], photo["mtime"], photo["size"]):
                    continue
                embedding, problem = (None, photo["problem"]) if photo["file"] is None else self._fingerprint(photo["file"])
                self.faces[user_id] = {"photo": photo["photo"], "mtime": photo["mtime"], "size": photo["size"],
                                       "embedding": embedding, "problem": problem}
                changed = True
                read += 1
            if changed:
                self._save()
            self._last_sync = time.time()
            if read:
                log.info("Reference photos: %d read, %d ready", read, self.count())
            return self.status()

    # --- reading, used by every clock-in ----------------------------------------------------------------

    def matrix(self) -> tuple[list[str], np.ndarray]:
        """Everyone's fingerprint as one table, to compare a face with all staff in one step."""
        ids = [uid for uid, saved in self.faces.items() if saved.get("embedding")]
        if not ids:
            return [], np.zeros((0, 128), dtype=np.float32)
        return ids, np.array([self.faces[uid]["embedding"] for uid in ids], dtype=np.float32)

    def count(self) -> int:
        return sum(1 for saved in self.faces.values() if saved.get("embedding"))

    def status(self) -> dict:
        return {
            "enrolled": self.count(),
            "problems": [{"user_id": uid, "problem": saved["problem"]} for uid, saved in self.faces.items() if saved.get("problem")],
            "pending": 0,
            "running": False,
            "last_sync": datetime.fromtimestamp(self._last_sync, timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ") if self._last_sync else None,
            "last_error": None,
        }
