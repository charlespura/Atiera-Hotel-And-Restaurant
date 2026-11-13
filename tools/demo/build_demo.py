#!/usr/bin/env python3
"""Build the narrated demo from real browser recordings; see docs/demonstration.md.

Requires ffmpeg/ffprobe and the local capture/narration directories. This tool
never draws replacement application UI or opens application databases.
"""
import argparse
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]
STORY = json.loads(Path(__file__).with_name('storyboard.json').read_text())
OUT = ROOT / 'public/assets/media/demo'


def probe(file):
    return json.loads(subprocess.check_output([
        'ffprobe', '-v', 'error', '-show_streams', '-show_format', '-of', 'json', str(file)
    ]))


def timestamp(seconds):
    ms = round(seconds * 1000)
    return f'{ms // 3600000:02}:{ms // 60000 % 60:02}:{ms // 1000 % 60:02}.{ms % 1000:03}'


def concat_file(file, paths):
    # ffmpeg concat syntax uses single quotes and its own escape rules.
    file.write_text(''.join("file '" + str(p.resolve()).replace("'", "'\\''") + "'\n" for p in paths))


def run(*args):
    subprocess.run(['ffmpeg', '-v', 'error', '-y', *map(str, args)], check=True)


def build(voices, captures):
    manifest = json.loads((captures / 'capture.json').read_text())
    by_id = {s['id']: s for s in manifest}
    chapters, start = [], 0
    for scene in STORY:
        if scene['id'] not in by_id:
            raise ValueError(f"Missing real UI capture: {scene['id']}")
        capture = by_id[scene['id']]
        video = captures / capture['file']
        audio = voices / (scene['id'] + '.aiff')
        video_info, audio_info = probe(video), probe(audio)
        duration = float(video_info['format']['duration'])
        voice_duration = float(audio_info['format']['duration'])
        streams = [s for s in video_info['streams'] if s['codec_type'] == 'video']
        if len(streams) != 1 or (streams[0]['width'], streams[0]['height']) != (1600, 900):
            raise ValueError(f'Unexpected capture dimensions: {video}')
        if duration < voice_duration + .2:
            raise ValueError(f"Capture is shorter than narration: {scene['id']}")
        chapters.append({**scene, 'start': start, 'duration': duration, 'video': video, 'audio': audio})
        start += duration

    OUT.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix='.build-', dir=OUT) as temp:
        temp = Path(temp)
        audio_files = []
        for scene in chapters:
            audio_file = temp / (scene['id'] + '.wav')
            run('-i', scene['audio'], '-af', 'adelay=200,apad', '-t', scene['duration'], '-ar', 44100, '-ac', 1, audio_file)
            audio_files.append(audio_file)
        concat_file(temp / 'audio.txt', audio_files)
        concat_file(temp / 'video.txt', [s['video'] for s in chapters])
        run('-f', 'concat', '-safe', 0, '-i', temp / 'audio.txt', '-c', 'copy', temp / 'narration.wav')
        run('-f', 'concat', '-safe', 0, '-i', temp / 'video.txt', '-i', temp / 'narration.wav',
            '-c:v', 'copy', '-c:a', 'aac', '-b:a', '160k', '-movflags', '+faststart',
            '-shortest', temp / 'atiera-hr3-demo.mp4')
        public = [{k: s[k] for k in ('id', 'chapter', 'start', 'duration', 'narration')} for s in chapters]
        (temp / 'chapters.json').write_text(json.dumps(public, indent=2) + '\n')
        vtt = ['WEBVTT', '']
        for scene in chapters:
            words = scene['narration'].split()
            chunks = [' '.join(words[i:i + 10]) for i in range(0, len(words), 10)]
            speech_start = scene['start'] + .2
            speech_end = scene['start'] + scene['duration'] - .8
            for i, chunk in enumerate(chunks):
                a = speech_start + (speech_end - speech_start) * i / len(chunks)
                b = speech_start + (speech_end - speech_start) * (i + 1) / len(chunks)
                vtt.extend([f'{timestamp(a)} --> {timestamp(b)}', chunk, ''])
        (temp / 'captions.vtt').write_text('\n'.join(vtt))
        shutil.copyfile(captures / (STORY[0]['id'] + '.jpg'), temp / 'poster.jpg')
        final = probe(temp / 'atiera-hr3-demo.mp4')
        if abs(float(final['format']['duration']) - start) > .3:
            raise ValueError('The final video does not match its chapter timeline')
        if not any(s['codec_type'] == 'audio' for s in final['streams']):
            raise ValueError('The final video has no narration track')
        for name in ['atiera-hr3-demo.mp4', 'poster.jpg', 'captions.vtt', 'chapters.json']:
            (temp / name).replace(OUT / name)
    print(f'Built {start:.1f}s real UI walkthrough with {len(chapters)} chapters at {OUT}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--voices', type=Path, required=True)
    parser.add_argument('--captures', type=Path, help='Output directory from capture_demo.mjs')
    parser.add_argument('--prepare', action='store_true', help='Write narration text files only')
    args = parser.parse_args()
    if args.prepare:
        args.voices.mkdir(parents=True, exist_ok=True)
        for scene in STORY:
            (args.voices / (scene['id'] + '.txt')).write_text(scene['narration'])
    elif not args.captures:
        parser.error('--captures is required: the demo must use recordings of the actual UI')
    else:
        build(args.voices, args.captures)
