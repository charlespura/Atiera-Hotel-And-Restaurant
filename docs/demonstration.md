# Narrated system demonstration

The **Watch the HR3 walkthrough** button on sign-in and System Help opens a locally
hosted walkthrough of the **actual application UI**, from sign-in through
employee records, attendance, scheduling, timesheets, leave, reimbursement,
account security, reports, and returning to sign-in. It includes English
narration/captions, chapter jumps, a transcript, playback/fullscreen controls,
and an MP4 download.

The footage is captured from the running PHP application in its existing dark
theme. There are no redrawn dashboards or replacement UI illustrations. Names,
profile pictures, and personal information are masked in the recording tab.
Entered form examples are demonstration values. The recording shows forms and
existing statuses without submitting, approving, rejecting, deleting, or paying
live records. Sign-in and return-to-sign-in transitions show those pages without
recording real credentials or logging the user's original tab out.

The player offers two locally hosted videos:

- **Story demo · 2:38** (default): `public/assets/media/demo-preview/atiera-hr3-story-preview.mp4`, with natural generated Andrew neural narration, animated headings, camera movement, and word-highlighted captions embedded in the video. Its 13 chapters and transcript are in the adjacent `chapters.json`.
- **Full walkthrough · 4:00**: the original `public/assets/media/demo/atiera-hr3-demo.mp4`, preserved unchanged, with macOS Samantha narration, 14 chapters, and optional English WebVTT captions. These captions are approximately timed.

The reference recordings contained no audio tracks. The story narration is generated speech, not a human voice recording. Both versions use actual application footage.

## Files to deploy

Deploy **both** `public/assets/media/demo/` and `public/assets/media/demo-preview/`, together with the component, CSS, JavaScript and the updated sign-in/System Help templates. Each version has its own poster, chapters, transcript and download. Video and poster URLs include the media build's modification time. Playback has no external speech or video service dependency.

`resources/views/components/system-demo.php` reads both chapter files. Video preload is disabled until the player opens. Choosing another version pauses the previous audio and starts the selected video from the beginning. Only one video plays at a time. The story's captions are embedded, so a second caption track is not added to it.

Closing pauses narration, restores scrolling and returns focus to the launch button. Esc closes the native dialog. Returning resumes the selected version's position; opening after the video ends starts again. Workspace disposal pauses media and removes the page-owned handlers.

The rebuilding instructions below apply to the original full walkthrough only; they do not regenerate the story edit.

## Recording and rebuilding

Requires Node.js with native WebSocket support, Python 3, ffmpeg/ffprobe, macOS
with the Samantha voice, and Chrome with a separate recording profile. Pillow
is no longer required. Production only needs the generated media.

Edit `tools/demo/storyboard.json` for the chapter sequence and narration.
`tools/demo/capture-demo.mjs` contains the actual read-only UI steps. It creates
its own background tab in the already-authenticated recording browser; it does
not use the user's ordinary Chrome profile or read credentials.

1. Open a separate Chrome profile and sign into the local app yourself:

   ```sh
   '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' --remote-debugging-port=9238 --user-data-dir=/tmp/hr3-demo-browser http://localhost/AtieraHotelAndRestaurant/index.php
   ```

2. Complete the additional Claims verification in that browser if Claims is
   included. The capture script fails on an expired login or a locked Claims
   screen; it does not bypass either check.

3. Prepare and synthesize the narration locally:

   ```sh
   python3 tools/demo/build-demo.py --prepare --voices /tmp/hr3-demo-voices
   for chapter in login dashboard employee attendance schedule timesheet leave balances claims claimreview assistant security reports finish; do
     say -v Samantha -r 172 -f "/tmp/hr3-demo-voices/$chapter.txt" -o "/tmp/hr3-demo-voices/$chapter.aiff"
   done
   ```

4. Capture and build:

   ```sh
   node tools/demo/capture-demo.mjs --voices /tmp/hr3-demo-voices --output /tmp/hr3-demo-capture
   python3 tools/demo/build-demo.py --voices /tmp/hr3-demo-voices --captures /tmp/hr3-demo-capture
   ```

Override `--base` and `--cdp` when the local URL or debugging endpoint differs.
Use `--only schedule,leave` to recapture selected chapters in the same output
directory. Review `review.json` for unavailable controls and blocked requests,
then inspect the footage before building/deploying. The capture tab rejects
non-GET/HEAD network requests, mutation query parameters, employee sync calls,
and non-GET form submissions. Do not remove those recording guards.

The capture process uses the real local data behind the page, while masking
personal information in the captured DOM. Check new fields, cards, dialogs and
module layouts for additional personal information whenever the application
changes. Raw footage and audio stay in `/tmp` and are not deployment assets.

The builder requires every chapter's actual 1600×900 recording, checks that the
footage covers its narration, assembles H.264/AAC MP4 with fast-start metadata,
and writes the video, poster, WebVTT captions and chapter metadata together.
It refuses to generate replacement UI if a real capture is missing.
