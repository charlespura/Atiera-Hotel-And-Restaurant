"""Step 2 of the Live Office people: make them small enough for a web page.

    python3 pack_people.py <Microsoft-Rocketbox folder> <work folder> <models folder>

Needs `pip install numpy pillow opencv-python meshoptimizer`. Every person becomes <key>.bin (about 3,000 triangles)
and <key>.webp (one 1024 x 1024 picture), and all movements become motion.bin.

The picture holds the clothes on top (1024 x 768) and below them the head (512 x 256), extras such as loose hair or a
helmet (256 x 256) and two grey masks (256 x 128 each): cloth that takes the department colour, and what is cut out of
the extras. They are grey and apart because WebP smears colours next to each other.
"""

import ctypes
import glob
import json
import os
import struct
import sys

import cv2
import numpy as np
from meshoptimizer import simplifier
from PIL import Image

ROCKETBOX, WORK, OUT = sys.argv[1:4]
HERE = os.path.dirname(os.path.abspath(__file__))
CAST = json.load(open(os.path.join(HERE, 'people.json')))
TRIANGLES = 3000
METRES = 2.2  # largest coordinate the 16-bit numbers can hold


def simplify(faces, points, detail):
    """Fewer triangles where nobody will notice. The Python package leaves out the C types of this call."""
    call = simplifier.lib.meshopt_simplifyWithAttributes
    uints, floats = ctypes.POINTER(ctypes.c_uint), ctypes.POINTER(ctypes.c_float)
    size = ctypes.c_size_t
    call.argtypes = [uints, uints, size, floats, size, size, floats, size, floats, size, ctypes.c_void_p, size, ctypes.c_float, ctypes.c_uint, floats]
    call.restype = size
    points, detail = points.astype('f4').copy(), detail.astype('f4').copy()
    small, weights = np.zeros_like(faces), np.ones(detail.shape[1], 'f4')
    count = call(
        small.ctypes.data_as(uints), faces.ctypes.data_as(uints), len(faces), points.ctypes.data_as(floats), len(points), 12,
        detail.ctypes.data_as(floats), detail.shape[1] * 4, weights.ctypes.data_as(floats), detail.shape[1],
        None, TRIANGLES * 3, 0.05, 0, None,
    )
    return small[:count]


def read(path, size):
    picture = Image.open(path)
    alpha = picture.getchannel('A') if picture.mode == 'RGBA' else None
    small = lambda im: np.asarray(im.resize(size, Image.LANCZOS), 'f4') / 255
    return small(picture.convert('RGB')), small(alpha) if alpha else np.ones(size[::-1], 'f4')


def lab(rgb):
    return cv2.cvtColor(np.clip(rgb, 0, 1).astype('f4'), cv2.COLOR_RGB2LAB)


def rgb(values):
    return np.clip(cv2.cvtColor(values.astype('f4'), cv2.COLOR_LAB2RGB), 0, 1)


def soften(mask, pixels):
    return cv2.GaussianBlur(mask.astype('f4'), (0, 0), pixels)


def smoothstep(low, high, value):
    t = np.clip((value - low) / (high - low), 0, 1)
    return t * t * (3 - 2 * t)


def face_colour(head):
    """Skin colour from the cheeks, which are always in the same place of the head picture."""
    h, w = head.shape[:2]
    patch = lab(head)[int(h * 0.27):int(h * 0.36), int(w * 0.40):int(w * 0.60)].reshape(-1, 3)
    return np.median(patch, 0)


def skin_mask(picture, tone):
    values = lab(picture)
    away = np.hypot(values[..., 1] - tone[1], values[..., 2] - tone[2])
    light = values[..., 0]
    return soften((1 - smoothstep(9, 17, away)) * smoothstep(18, 34, light), 1.2)


def tan(picture, mask, tone, target):
    """Moves the skin to another colour and keeps its shading, pores and lips."""
    values = lab(picture)
    goal = lab(np.array([[[int(target[i:i + 2], 16) / 255 for i in (1, 3, 5)]]], 'f4'))[0, 0]
    moved = values.copy()
    moved[..., 0] = values[..., 0] * (goal[0] / tone[0])
    moved[..., 1:] = values[..., 1:] + (goal[1:] - tone[1:]) * 0.92
    return rgb(values + (moved - values) * mask[..., None])


def hair_mask(head, tone):
    """Hair is the part of the head that is not smooth skin."""
    light = lab(head)[..., 0]
    rough = np.sqrt(np.maximum(cv2.blur(light * light, (9, 9)) - cv2.blur(light, (9, 9)) ** 2, 0))
    h, w = light.shape
    y, x = np.mgrid[0:h, 0:w] / np.array([h, w])[:, None, None]
    face = smoothstep(1.25, 0.85, np.hypot((x - 0.5) / 0.19, (y - 0.33) / 0.24))
    neck = smoothstep(0.36, 0.46, y) * smoothstep(0.50, 0.32, np.abs(x - 0.5))
    return soften(smoothstep(1.6, 3.6, rough) * (1 - face) * (1 - neck), 2.5)


def cloth_mask(kind, body, skin):
    """The part of the clothes that takes the department colour. Seams and folds inside it are filled in."""
    hsv = cv2.cvtColor(body.astype('f4'), cv2.COLOR_RGB2HSV)
    hue, sat, val = hsv[..., 0], hsv[..., 1], hsv[..., 2]
    h, w = hue.shape
    y, x = np.mgrid[0:h, 0:w] / np.array([h, w])[:, None, None]
    side = np.abs(x - 0.5)
    bare = cv2.morphologyEx((skin > 0.6).astype('u1'), cv2.MORPH_OPEN, np.ones((15, 15))) > 0
    bare = cv2.dilate(bare.astype('u1'), np.ones((9, 9))) * (skin > 0.3) > 0  # hands and legs, not single folds
    rules = {
        'white': (sat < 0.24) & (val > 0.36),
        'blue': (hue > 185) & (hue < 235) & (val > 0.36),
        'violet': (hue > 210) & (hue < 265) & (sat > 0.15) & (val > 0.13),
        'jacket': ~((hue > 180) & (hue < 260) & (sat > 0.09)) & (val > 0.34) & (y < 0.745) & ~((side > 0.24) & (y < 0.29)),
        'brown': (sat > 0.06) & (sat < 0.45) & (val > 0.16) & (val < 0.66) & (hue < 48) & (y < 0.86),
        'vest': (side < 0.172) & (y < 0.735) & (val > 0.3),
        'scarf': (side < 0.085 * np.clip(1 - (y - 0.41) / 0.075, 0, 1)) & (y > 0.33),
    }
    mask = rules[kind].astype('u1')
    mask = cv2.morphologyEx(mask, cv2.MORPH_OPEN, np.ones((5, 5)))
    mask = cv2.morphologyEx(mask, cv2.MORPH_CLOSE, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (27, 27)))
    if kind != 'jacket':  # that rule leaves the hands out by itself, and pink cloth looks like skin
        mask[bare] = 0
    return soften(mask, 1.2)


def neutral(body, mask, contrast=1.0):
    """Cloth without its own colour, about as light as linen, so any department colour can go on it."""
    light = cv2.cvtColor(body.astype('f4'), cv2.COLOR_RGB2GRAY)
    around = cv2.GaussianBlur(light * mask, (0, 0), 60) / np.maximum(cv2.GaussianBlur(mask, (0, 0), 60), 0.02)
    cloth = np.clip(0.8 * (light / np.maximum(around, 0.03)) ** contrast, 0, 1)[..., None].repeat(3, -1)
    return body + (cloth - body) * mask[..., None]


def picture_of(key, entry, materials):
    folder = os.path.join(ROCKETBOX, 'Assets/Avatars', entry['from'], 'Textures')
    find = lambda word: next(iter(sorted(glob.glob(os.path.join(folder, '*_' + word + '_color*.tga')))), None)
    body, _ = read(find('body'), (1024, 1024))
    head, _ = read(find('head'), (1024, 1024))
    if entry.get('face'):  # another face on the same body: all heads of the library unfold the same way
        head, _ = read(glob.glob(os.path.join(ROCKETBOX, 'Assets/Avatars', entry['face'], 'Textures/*_head_color*.tga'))[0], (1024, 1024))
    extra_name = next((m.split('_')[-1] for m in materials if m.split('_')[-1] not in ('body', 'head')), None)
    extra, cut = read(find(extra_name), (512, 512)) if extra_name and find(extra_name) else (np.zeros((512, 512, 3), 'f4'), np.ones((512, 512), 'f4'))

    tone = face_colour(head)
    skin = skin_mask(body, tone)
    if entry.get('hair'):
        mask = hair_mask(head, tone)[..., None]
        grey = head.mean(-1, keepdims=True)
        head = head + ((head * 0.45 + grey * 0.55) * entry['hair'] - head) * mask
        extra = (extra * 0.45 + extra.mean(-1, keepdims=True) * 0.55) * entry['hair']
    if entry.get('skin'):
        face = skin_mask(head, tone)
        if entry.get('hair'):
            face *= 1 - hair_mask(head, tone) * 0.7
        head = tan(head, face, tone, entry['skin'])
        body = tan(body, skin, tone, entry['skin'])

    mask = np.zeros(body.shape[:2], 'f4')
    if entry.get('cloth'):
        mask = cloth_mask(entry['cloth'], body, skin)
        body = neutral(body, mask, entry.get('contrast', 1.0))
    if entry.get('wear') == 'cook':  # the two rows of buttons of a cook's jacket
        for side in (474, 550):
            for row in range(500, 720, 44):
                cv2.circle(body, (side, row), 6, (0.32, 0.31, 0.3), -1, cv2.LINE_AA)
    if entry.get('wear') == 'driver':  # a navy chauffeur's cap instead of the white officer's one
        hsv = cv2.cvtColor(head.astype('f4'), cv2.COLOR_RGB2HSV)
        cap = soften(((hsv[..., 1] < 0.2) & (hsv[..., 2] > 0.35)).astype('f4') * (np.mgrid[0:1024, 0:1024][0] > 590), 1)
        head = head * (1 - cap[..., None]) + head * np.array([0.13, 0.17, 0.27], 'f4') * cap[..., None]

    # Photos of cloth and skin come dark; lift them a little so faces read from across a room
    body, head = body ** 0.88, head ** 0.86

    sheet = np.zeros((1024, 1024, 3), 'f4')
    size = lambda image, w, h: cv2.resize(image, (w, h), interpolation=cv2.INTER_AREA)
    sheet[:768] = size(body, 1024, 768)
    sheet[768:, :512] = size(head, 512, 256)
    sheet[768:, 512:768] = size(extra ** 0.9, 256, 256)
    sheet[768:896, 768:] = size(mask, 256, 128)[..., None]
    sheet[896:, 768:] = size(cut, 256, 128)[..., None]
    Image.fromarray((np.clip(sheet, 0, 1) * 255 + 0.5).astype('u1')).save(os.path.join(OUT, key + '.webp'), quality=76, method=6)
    return extra_name


def person(key, entry):
    data = np.load(os.path.join(WORK, key + '.npz'))
    materials = [str(m) for m in data['materials']]
    extra = picture_of(key, entry, materials)
    points, normals, uvs = data['points'], data['normals'], data['uvs'] % 1.0001
    kinds = np.array([1 if m.endswith('head') else 0 if m.endswith('body') else 2 if extra == 'opacity' else 3 for m in materials], 'u1')[data['parts']]
    faces = data['faces'].reshape(-1).astype('u4')

    uv = uvs.copy()
    uv[:, 1] = 1 - uv[:, 1]  # rows of the picture, top first
    place = {0: (0, 0, 1, 0.75), 1: (0, 0.75, 0.5, 0.25), 2: (0.5, 0.75, 0.25, 0.25), 3: (0.5, 0.75, 0.25, 0.25)}
    for kind, (x, y, w, h) in place.items():
        mine = kinds == kind
        uv[mine] = uv[mine] * [w, h] + [x, y]

    detail = np.concatenate([normals * 0.35, uv * 1.6], 1)  # shading and seams count as detail
    faces = simplify(faces, points, detail)
    used, faces = np.unique(faces, return_inverse=True)
    points, normals, uv, kinds = points[used], normals[used], uv[used], kinds[used]
    bones, weights = data['bones'][used], data['weights'][used]
    whole = np.round(weights * 255).astype('i4')
    whole[:, 0] += 255 - whole.sum(1)

    normals = normals / np.maximum(np.linalg.norm(normals, axis=1, keepdims=True), 1e-6)
    buffers = [
        np.round(points / METRES * 32767).astype('<i2'), np.round(normals * 127).astype('i1'),
        np.round(np.clip(uv, 0, 1) * 65535).astype('<u2'), bones.astype('u1'), whole.astype('u1'), kinds.astype('u1'),
        faces.astype('<u2'),
    ]
    head = {
        'points': len(points), 'triangles': len(faces) // 3, 'metres': METRES,
        'rest': [[round(float(v), 5) for v in (*p, *q)] for p, q in zip(data['rest_place'], data['rest_turn'])],
    }
    write(os.path.join(OUT, key + '.bin'), head, buffers)
    size = os.path.getsize(os.path.join(OUT, key + '.bin')) + os.path.getsize(os.path.join(OUT, key + '.webp'))
    print(f"{key:10} {len(points)} points {len(faces) // 3} triangles {size // 1024} KB")


def write(path, head, buffers):
    """A line of JSON (padded to 4 bytes) and then the numbers, each list starting on 4 bytes."""
    text = json.dumps(head, separators=(',', ':')).encode()
    text += b' ' * (-(len(text) + 4) % 4)
    with open(path, 'wb') as file:
        file.write(struct.pack('<I', len(text)) + text)
        for numbers in buffers:
            raw = numbers.tobytes()
            file.write(raw + b'\0' * (-len(raw) % 4))


def motions():
    head, buffers = {'bones': CAST['bones'], 'sexes': {}}, []
    for sex in 'mf':
        data = np.load(os.path.join(WORK, 'motion-' + sex + '.npz'))
        clips = {}
        for key in CAST['motions']:
            turns, places = data[key + '_turns'], data[key + '_places']
            fps, travel, loops = data[key + '_info']
            turns = turns * np.where(turns[..., 3:] < 0, -1, 1)  # w is left out, so it must be positive
            clips[key] = {'frames': len(turns), 'fps': round(float(fps), 2), 'travel': round(float(travel), 3), 'loops': bool(loops)}
            buffers.append(np.round(turns[..., :3] * 32767).astype('<i2'))
            buffers.append(np.round(places / METRES * 32767).astype('<i2'))
        head['sexes'][sex] = {'hip': round(float(data['hip'][0]), 4), 'clips': clips}
    head['metres'] = METRES
    write(os.path.join(OUT, 'motion.bin'), head, buffers)
    print('motion.bin', os.path.getsize(os.path.join(OUT, 'motion.bin')) // 1024, 'KB')


os.makedirs(OUT, exist_ok=True)
only = sys.argv[4:]
if not only or 'motion' in only:
    motions()
for key, entry in CAST['people'].items():
    if not only or key in only:
        person(key, entry)
