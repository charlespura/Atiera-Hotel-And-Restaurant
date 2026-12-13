"""Start the service: python -m atiera_face (start.sh does this inside the .venv).

The first run downloads the three model files (about 43 MB) into python/face_service/models, and MediaPipe's
browser files (about 10 MB) into public/assets/vendor/mediapipe for the clock-in page.
"""
import logging
import sys

import uvicorn

from .models import BROWSER_FILES, download, missing
from .settings import load_settings


def main() -> int:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    settings = load_settings()
    problems = settings.problems()
    if problems:
        for problem in problems:
            print(f"Cannot start: {problem}", file=sys.stderr)
        return 1
    say = lambda text: print(text, flush=True)
    if missing(settings.models_dir):
        try:
            download(settings.models_dir, say)
        except RuntimeError as error:
            print(f"Cannot start: {error}", file=sys.stderr)
            return 1
    if missing(settings.browser_dir, BROWSER_FILES):
        try:
            download(settings.browser_dir, say, BROWSER_FILES, copy_from=settings.models_dir)
        except RuntimeError as error:  # the clock-in page still works with the internet copy
            print(f"Note: {error} The clock-in page will load MediaPipe from the internet meanwhile.", flush=True)

    from .server import create_app  # loads the models
    app = create_app(settings)
    print(f"ATIERA face service on http://{settings.host}:{settings.port} "
          f"(runs on this computer: YuNet + SFace + MediaPipe, no cloud)", flush=True)
    uvicorn.run(app, host=settings.host, port=settings.port, log_level="warning")
    return 0


if __name__ == "__main__":
    sys.exit(main())
