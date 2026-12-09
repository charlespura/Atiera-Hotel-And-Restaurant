"""The HTTP side: three endpoints for PHP (public/hr3/time-check/verify-python.php), on 127.0.0.1 only.

  GET  /health      is the service up, and how many staff faces are ready
  POST /faces/sync  {"users": [{"user_id", "path"}]}  read new or changed reference photos
  POST /verify      {"frames": {"main", "blink", "move"}, "users": [...]}  who is at the camera

Every request must carry the X-Face-Token header equal to FACE_SERVICE_TOKEN in .env.
"""
from __future__ import annotations

import hmac

from fastapi import Depends, FastAPI, Header, HTTPException, Request
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field

from . import __version__
from .references import ReferenceFaces
from .settings import Settings, load_settings
from .verify import verify_frames

MAX_BODY = 6_000_000  # three camera frames are about 0.3 MB


class Person(BaseModel):
    user_id: str = Field(min_length=1, max_length=64, pattern=r"^[A-Za-z0-9_.-]+$")
    path: str = Field(min_length=1, max_length=1024)


class SyncRequest(BaseModel):
    users: list[Person] = Field(default_factory=list, max_length=5000)


class VerifyRequest(BaseModel):
    frames: dict[str, str]
    users: list[Person] | None = Field(default=None, max_length=5000)


def create_app(settings: Settings | None = None, engine=None, references: ReferenceFaces | None = None) -> FastAPI:
    settings = settings or load_settings()
    if engine is None:
        from .engine import LocalEngine
        engine = LocalEngine(settings.models_dir)
    references = references or ReferenceFaces(engine, settings.reference_root, settings.state_file)

    app = FastAPI(title="ATIERA face service", version=__version__, docs_url=None, redoc_url=None, openapi_url=None)
    app.state.references = references

    @app.middleware("http")
    async def limit_body(request: Request, call_next):
        if int(request.headers.get("content-length") or 0) > MAX_BODY:
            return JSONResponse({"detail": "request too large"}, status_code=413)
        return await call_next(request)

    def require_token(x_face_token: str = Header(default="")) -> None:
        if not settings.token or not hmac.compare_digest(x_face_token.encode(), settings.token.encode()):
            raise HTTPException(status_code=401, detail="wrong or missing X-Face-Token")

    def people(users: list[Person] | None) -> list[dict]:
        return [user.model_dump() for user in users or []]

    @app.get("/health", dependencies=[Depends(require_token)])
    def health() -> dict:
        return {"ok": True, "engine": engine.model_id, "version": __version__, "faces": references.status()}

    @app.post("/faces/sync", dependencies=[Depends(require_token)])
    def sync(body: SyncRequest) -> dict:
        return {"ok": True, "faces": references.sync(people(body.users))}

    @app.post("/verify", dependencies=[Depends(require_token)])
    def verify(body: VerifyRequest) -> dict:
        if body.users is not None:
            references.sync(people(body.users))  # new or changed photos are read first (a fraction of a second each)
        return verify_frames(body.frames, engine, references, settings.match_threshold)

    return app
