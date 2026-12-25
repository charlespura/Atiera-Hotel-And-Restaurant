"""Makes surfaces/light.bin, the light of a real room that everything in the Live Office reflects.

    npm pack @pmndrs/assets      (its hdri/ panoramas are from Poly Haven, CC0)
    python3 make_light.py package/hdri/apartment.exr.js ../../resources/js/lib/live-office/surfaces/light.bin

The panorama is made small (192 x 96), its colour is brought closer to white, and rows of ceiling lamps are added: the
rooms of the Live Office have no ceiling, but brass and marble should look as if they had one. Every point is stored as
three 9-bit numbers with one shared exponent (RGB9E5), which graphics cards read directly.

Needs: pip install bpy numpy opencv-python-headless
"""
import base64
import re
import sys
import tempfile

import bpy
import cv2
import numpy as np

WIDTH, HEIGHT = 192, 96


def panorama(path):
    """The picture as light values, top row first. The package keeps it as text inside a .js file."""
    with open(path) as script, tempfile.NamedTemporaryFile(suffix='.exr', delete=False) as picture:
        picture.write(base64.b64decode(re.search(r'base64,([A-Za-z0-9+/=]+)', script.read())[1]))
    image = bpy.data.images.load(picture.name)
    image.colorspace_settings.name = 'Non-Color'
    pixels = np.empty(len(image.pixels), 'f4')
    image.pixels.foreach_get(pixels)
    return pixels.reshape(image.size[1], image.size[0], 4)[::-1, :, :3]


def lamps():
    """Square lamps on a ceiling one unit above the viewer, brightest overhead."""
    v, u = np.meshgrid((np.arange(HEIGHT) + 0.5) / HEIGHT, (np.arange(WIDTH) + 0.5) / WIDTH, indexing='ij')
    up = np.cos(v * np.pi)
    x, z = np.sin(v * np.pi) * np.sin(u * 2 * np.pi), np.sin(v * np.pi) * np.cos(u * 2 * np.pi)
    over = up > 0.12
    x, z = (np.where(over, side / np.maximum(up, 0.12), 0) for side in (x, z))
    from_middle = np.maximum(np.abs((x / 0.62) % 1 - 0.5), np.abs((z / 0.62) % 1 - 0.5))
    return np.clip((0.17 - from_middle) / 0.05, 0, 1) * over * np.clip(1.6 - np.hypot(x, z) * 0.28, 0, 1), v


def rgb9e5(light):
    bias, bits, largest = 15, 9, 31
    light = np.clip(light, 0, (2 ** bits - 1) / 2 ** bits * 2 ** (largest - bias))
    top = light.max(-1)
    exponent = np.maximum(-bias - 1, np.floor(np.log2(np.maximum(top, 1e-20)))) + 1 + bias
    scale = 2.0 ** (exponent - bias - bits)
    exponent = np.where(np.floor(top / scale + 0.5) == 2 ** bits, exponent + 1, exponent)
    scale = 2.0 ** (exponent - bias - bits)
    red, green, blue = np.moveaxis(np.floor(light / scale[..., None] + 0.5).astype('u4'), -1, 0)
    return red | (green << 9) | (blue << 18) | (exponent.astype('u4') << 27)


source, target = sys.argv[1:]
room = cv2.resize(panorama(source), (WIDTH, HEIGHT), interpolation=cv2.INTER_AREA)
mean = room.mean((0, 1))
room = room * (np.array([1.0, 0.955, 0.9]) * mean.mean() / mean)
room = room / room.mean() * 0.66
spots, down = lamps()
room += spots[..., None] * np.array([5.2, 4.6, 3.7])
room[down > 0.55] *= 0.8
rgb9e5(room).astype('<u4').tofile(target)
print('mean', room.mean((0, 1)).round(3), 'brightest', round(float(room.max()), 1))
