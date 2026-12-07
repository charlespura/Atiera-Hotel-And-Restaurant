"""Settings for the face service, read from the project's .env (the same file PHP reads).

Real environment variables win over the file, like app_env() in app/Support/system/env.php.
"""
from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

SERVICE_DIR = Path(__file__).resolve().parent.parent  # python/face_service
PROJECT_ROOT = SERVICE_DIR.parent.parent              # the AtieraHotelAndRestaurant folder


def read_env_file(path: Path) -> dict[str, str]:
    """A plain KEY=value reader: comments, blank lines, "export ", and quoted values."""
    values: dict[str, str] = {}
    try:
        text = path.read_text(encoding="utf-8")
    except OSError:
        return values
    for line in text.splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        if line.startswith("export "):
            line = line[len("export "):].strip()
        key, value = line.split("=", 1)
        key, value = key.strip(), value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in "\"'":
            value = value[1:-1]
        elif " #" in value:
            value = value.split(" #", 1)[0].rstrip()
        values[key] = value
    return values


@dataclass(frozen=True)
class Settings:
    token: str
    host: str
    port: int
    match_threshold: float
    reference_root: Path
    state_file: Path
    models_dir: Path
    browser_dir: Path = PROJECT_ROOT / "public" / "assets" / "vendor" / "mediapipe"

    def problems(self) -> list[str]:
        """Settings the service cannot run without, in plain words."""
        missing = []
        if len(self.token) < 24:
            missing.append("FACE_SERVICE_TOKEN in .env must be at least 24 characters")
        if self.host not in ("127.0.0.1", "localhost", "::1"):
            missing.append("FACE_SERVICE_HOST must be 127.0.0.1 so only this computer can reach the service")
        if not 0.2 <= self.match_threshold <= 0.9:
            missing.append("FACE_MATCH_THRESHOLD must be between 0.2 and 0.9 (default 0.40)")
        return missing


def load_settings(env_file: Path | None = None) -> Settings:
    file_values = read_env_file(env_file or PROJECT_ROOT / ".env")

    def setting(key: str, default: str = "") -> str:
        value = os.environ.get(key)
        if value:
            return value
        return file_values.get(key) or default

    def number(key: str, default: float) -> float:
        try:
            return float(setting(key, str(default)))
        except ValueError:
            return default

    return Settings(
        token=setting("FACE_SERVICE_TOKEN"),
        host=setting("FACE_SERVICE_HOST", "127.0.0.1"),
        port=int(number("FACE_SERVICE_PORT", 5001)),
        # How alike two faces must be (SFace cosine similarity, -1..1) to be the same person.
        # OpenCV's published value is 0.363; 0.40 is a little stricter.
        match_threshold=number("FACE_MATCH_THRESHOLD", 0.40),
        reference_root=PROJECT_ROOT / "storage" / "private" / "hr" / "faces",  # private: not under public/
        state_file=SERVICE_DIR / "data" / "reference_faces.json",
        models_dir=SERVICE_DIR / "models",
        browser_dir=PROJECT_ROOT / "public" / "assets" / "vendor" / "mediapipe",
    )
