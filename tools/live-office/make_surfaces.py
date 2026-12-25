"""Paints the surfaces of the Live Office: wood, cloth, leather, marble, carpet, asphalt and so on.

    python3 make_surfaces.py <models folder>

Needs `pip install numpy scipy pillow opencv-python`. Nothing is photographed or downloaded: every picture is made of
noise that repeats without a seam. `grain.webp` holds the furniture grains under each other (grey around 50%, they
multiply the colour of a piece); the floor-*.webp pictures have their own colour.
"""

import os
import sys

import cv2
import numpy as np
from PIL import Image
from scipy.spatial import cKDTree

OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)


def grid(size):
    return np.meshgrid(np.arange(size) / size, np.arange(size) / size)


def noise(size, seed, across=8.0, down=8.0, fall=2.0):
    """Cloudy noise that repeats: `across` and `down` are how many blobs fit, `fall` how fast detail fades. Mean 0, spread 1."""
    roll = np.random.default_rng(seed)
    u, v = np.meshgrid(np.fft.fftfreq(size) * size, np.fft.fftfreq(size) * size)
    strength = 1 / (1 + np.hypot(u / across, v / down) ** fall)
    strength[0, 0] = 0
    field = np.fft.ifft2(np.fft.fft2(roll.standard_normal((size, size))) * strength).real
    return ((field - field.mean()) / field.std()).astype('f4')


def cells(size, count, seed):
    """Distances to the nearest and second nearest of `count` random points, with wrap-around."""
    points = np.random.default_rng(seed).random((count, 2))
    x, y = grid(size)
    near, _ = cKDTree(points, boxsize=1).query(np.stack([x.ravel(), y.ravel()], 1), k=2)
    return (near.reshape(size, size, 2) * np.sqrt(count)).astype('f4')


def step(low, high, value):
    t = np.clip((value - low) / (high - low), 0, 1)
    return t * t * (3 - 2 * t)


def warp(field, dx, dy):
    size = field.shape[0]
    x, y = np.meshgrid(np.arange(size, dtype='f4'), np.arange(size, dtype='f4'))
    return cv2.remap(field.astype('f4'), (x + dx.astype('f4')) % size, (y + dy.astype('f4')) % size, cv2.INTER_LINEAR, borderMode=cv2.BORDER_WRAP)


def toned(light, dark_colour, light_colour):
    """Grey 0..1 => between two colours."""
    t = np.clip(light, 0, 1)[..., None]
    return np.array(dark_colour, 'f4') * (1 - t) + np.array(light_colour, 'f4') * t


def save(name, picture, quality=80):
    path = os.path.join(OUT, name + '.webp')
    Image.fromarray((np.clip(picture, 0, 1) * 255 + 0.5).astype('u1')).save(path, quality=quality, method=6)
    print(f'{name:16} {picture.shape[1]} x {picture.shape[0]}  {os.path.getsize(path) // 1024} KB')


def wood(size, seed, rings=7.0):
    """Light 0..1 of a board whose grain runs from left to right."""
    x, y = grid(size)
    bend = noise(size, seed, 1.2, 2.5, 3) * 0.55 + noise(size, seed + 1, 3, 9, 2.5) * 0.10
    ring = 0.5 + 0.5 * np.sin(2 * np.pi * (y * rings + bend))
    ring = ring ** 1.6
    streak = noise(size, seed + 2, 2.5, 90, 1.7)
    fibre = noise(size, seed + 3, 10, 240, 1.4)
    pores = step(1.35, 2.3, noise(size, seed + 4, 14, 200, 1.6))
    cloud = noise(size, seed + 5, 2, 3, 2.5)
    return np.clip(0.55 - 0.20 * ring + 0.075 * streak + 0.045 * fibre - 0.26 * pores + 0.05 * cloud, 0, 1)


def weave(size, threads, seed):
    """Light of a plain weave: every thread goes over and under the next."""
    x, y = grid(size)
    roll = np.random.default_rng(seed)
    u, v = x * threads, y * threads
    i, j = np.floor(u).astype(int) % threads, np.floor(v).astype(int) % threads
    a, b = u % 1 - 0.5, v % 1 - 0.5
    over = (i + j) % 2 == 0
    round_warp = np.cos(a * np.pi) * (0.72 + 0.28 * np.cos(b * np.pi * 0.9))
    round_weft = np.cos(b * np.pi) * (0.72 + 0.28 * np.cos(a * np.pi * 0.9))
    tone_warp, tone_weft = roll.normal(0, 0.05, threads)[i], roll.normal(0, 0.05, threads)[j]
    light = np.where(over, round_warp + tone_warp, round_weft + tone_weft)
    return 0.30 + 0.30 * light + 0.03 * noise(size, seed + 9, 60, 60, 1.2) + 0.025 * noise(size, seed + 8, 4, 4, 2.5)


def leather(size, seed):
    near = cells(size, 1500, seed)
    crease = step(0.02, 0.30, near[..., 1] - near[..., 0])
    fold = noise(size, seed + 1, 4, 4, 2.6)
    return 0.34 + 0.20 * crease + 0.035 * fold + 0.02 * noise(size, seed + 2, 120, 120, 1.2)


def marble_veins(size, seed, width=0.05):
    """1 on a vein, 0 beside it: the zero lines of a badly bent cloud."""
    bend_x, bend_y = noise(size, seed, 3, 3, 2.4) * size * 0.05, noise(size, seed + 1, 3, 3, 2.4) * size * 0.05
    field = warp(noise(size, seed + 2, 2.2, 3.2, 2.6), bend_x, bend_y)
    strength = np.clip(0.55 + 0.45 * noise(size, seed + 3, 3, 3, 2.2), 0.05, 1)
    return np.exp(-np.abs(field) / width) * strength


def grains():
    size = 512
    x, y = grid(size)
    warm = lambda light, amount: toned(light, (0.5 - amount, 0.5 - amount * 1.12, 0.5 - amount * 1.3), (0.5 + amount, 0.5 + amount * 0.96, 0.5 + amount * 0.88))
    grey = lambda light: np.clip(light, 0, 1)[..., None].repeat(3, -1)
    centred = lambda light: light - light.mean() + 0.5
    board = centred(wood(size, 11))
    veins = np.maximum(marble_veins(size, 40, 0.045), 0.5 * marble_veins(size, 50, 0.02))
    layers = [
        grey(0.5 + 0.012 * noise(size, 1, 90, 90, 1.2) + 0.012 * noise(size, 2, 5, 5, 2.2)),  # painted wall
        warm(0.5 + (board - 0.5) * 0.6, 0.5),  # wood
        grey(centred(weave(size, 40, 21)) * 0.62 + 0.19),  # cloth
        grey(centred(leather(size, 31)) * 0.75 + 0.125),  # leather
        toned(0.56 + 0.03 * noise(size, 45, 3, 3, 2) - 0.30 * veins, (0.10, 0.085, 0.07), (0.86, 0.86, 0.86)) * 1.02,  # marble
        grey(0.5 + 0.045 * noise(size, 61, 1.5, 200, 1.1) + 0.02 * noise(size, 62, 2, 3, 2.5)),  # brushed metal
        grey(0.5 + 0.05 * noise(size, 71, 6, 6, 1.6) + 0.03 * noise(size, 72, 110, 110, 1.1) - 0.16 * step(1.9, 2.9, noise(size, 73, 70, 70, 1.8))),  # stone
        grey(0.5 + 0.02 * np.sin(2 * np.pi * y * 72) + 0.03 * noise(size, 81, 9, 60, 1.4) + 0.02 * noise(size, 82, 4, 4, 2)),  # cardboard
        grey(0.5 + 0.07 * np.cos(2 * np.pi * (x * 9 + np.abs(y - 0.5) * 5)) * step(0.0, 0.3, np.abs(y - 0.5)) + 0.03 * noise(size, 91, 8, 8, 2) + 0.16 * np.exp(-((y - 0.5) / 0.018) ** 2)),  # leaf
        grey(centred(1 - cells(size, 5200, 95)[..., 0]) * 0.42 + 0.29 + 0.02 * noise(size, 96, 4, 4, 2)),  # rug
    ]
    save('grain', np.concatenate(layers, 0), 82)


def slab_floor(size, across, seed, source, joint, joint_pixels, spread):
    """Square slabs, each cut from another place of a bigger picture, with a joint between them."""
    roll = np.random.default_rng(seed)
    big = source.shape[0]
    step_px = size // across
    floor = np.zeros((size, size, 3), 'f4')
    for i in range(across):
        for j in range(across):
            cut = source
            for _ in range(roll.integers(4)):
                cut = np.rot90(cut)
            a, b = roll.integers(0, big - step_px, 2)
            floor[i * step_px:(i + 1) * step_px, j * step_px:(j + 1) * step_px] = cut[a:a + step_px, b:b + step_px] * (1 + roll.normal(0, spread))
    x, y = np.meshgrid(np.arange(size), np.arange(size))
    edge = np.minimum(np.minimum(x % step_px, step_px - 1 - x % step_px), np.minimum(y % step_px, step_px - 1 - y % step_px))
    line = (1 - step(joint_pixels * 0.5, joint_pixels * 0.5 + 1.2, edge.astype('f4')))[..., None]
    return floor * (1 - line) + np.array(joint, 'f4') * line


def herringbone(size, periods, seed):
    """Lying plank where (x - y) mod 2n < n, standing plank elsewhere; each one is its own piece of oak."""
    roll = np.random.default_rng(seed)
    n = 5
    count = 2 * n * periods
    cell = size / count
    boards = [wood(512, 300 + i * 10, rings) for i, rings in enumerate((2.0, 3.5, 5.0, 3.0))]
    floor = np.zeros((size, size, 3), 'f4')

    def plank(px, py, lying):
        w, h = (round(n * cell), round(cell)) if lying else (round(cell), round(n * cell))
        board = boards[roll.integers(len(boards))]
        length, width = max(w, h), min(w, h)
        a, b = roll.integers(0, 512 - 60), roll.integers(0, 512 - min(length, 500))
        piece = cv2.resize(board[a:a + 60, b:b + min(length, 500)], (length, width), interpolation=cv2.INTER_AREA)
        tone = roll.normal(0, 0.055)
        piece = toned(piece * 0.6 + 0.3 + tone, (0.33, 0.215, 0.125), (0.83, 0.66, 0.475))
        distance = np.minimum(np.arange(width), width - 1 - np.arange(width))[:, None, None]
        ends = np.minimum(np.arange(length), length - 1 - np.arange(length))[None, :, None]
        piece = piece * (0.6 + 0.4 * step(0, 2.0, np.minimum(distance, ends).astype('f4')))
        if not lying:
            piece = piece.transpose(1, 0, 2)
        rows = (np.arange(piece.shape[0]) + round(py * cell)) % size
        columns = (np.arange(piece.shape[1]) + round(px * cell)) % size
        floor[np.ix_(rows, columns)] = piece

    for a in range(periods):
        for b in range(periods):
            for i in range(2 * n):
                plank(a * 2 * n + i, b * 2 * n + i, True)
                plank(a * 2 * n + i, b * 2 * n + i + 1, False)
    return floor


def floors():
    # Polished marble, 1 m slabs, 4 m a picture
    size = 1024
    veins = np.maximum(marble_veins(size, 400, 0.05), 0.6 * marble_veins(size, 410, 0.018))
    light = 0.90 + 0.022 * noise(size, 420, 4, 4, 2) - 0.36 * veins
    marble = toned(light, (0.40, 0.33, 0.25), (0.955, 0.93, 0.895))
    save('floor-marble', slab_floor(size, 4, 1, marble, (0.60, 0.47, 0.28), 1.6, 0.012), 82)

    # Honed limestone for the corridors, 0.9 m slabs, 3.6 m a picture
    bed = noise(size, 430, 2, 14, 1.8)
    pits = step(1.7, 2.8, noise(size, 431, 30, 90, 1.7))
    light = 0.68 + 0.018 * bed + 0.03 * noise(size, 432, 120, 120, 1.1) + 0.05 * noise(size, 433, 6, 6, 2) - 0.10 * pits
    stone = toned(light, (0.42, 0.35, 0.27), (0.90, 0.845, 0.76))
    save('floor-stone', slab_floor(size, 4, 2, stone, (0.50, 0.44, 0.36), 2.2, 0.022), 80)

    save('floor-oak', herringbone(size, 4, 3), 82)

    # Loop carpet in 0.5 m tiles, each a quarter turn from the next, 1 m a picture; grey, the page tints it
    size = 512
    loops = 1 - cells(size, 9000, 5)[..., 0]
    light = 0.66 + 0.20 * (loops - loops.mean()) + 0.035 * noise(size, 6, 3, 60, 1.4)
    half = size // 2
    pile = light.copy()
    pile[:half, half:] = np.rot90(light[:half, :half]) * 0.965
    pile[half:, :half] = np.rot90(light[half:, half:]) * 0.965
    x, y = np.meshgrid(np.arange(size) % half, np.arange(size) % half)
    seam = np.minimum(np.minimum(x, half - 1 - x), np.minimum(y, half - 1 - y))
    pile *= 0.88 + 0.12 * step(0, 2.5, seam.astype('f4'))
    save('floor-carpet', pile[..., None].repeat(3, -1), 78)

    # Kitchen tiles, 0.2 m, 1.6 m a picture
    glaze = 0.86 + 0.012 * noise(size, 440, 3, 3, 2)
    save('floor-tile', slab_floor(size, 8, 7, toned(glaze, (0.5, 0.52, 0.53), (0.93, 0.94, 0.94)), (0.55, 0.56, 0.56), 2.4, 0.022), 80)

    # Worn concrete, 6 m a picture
    size = 1024
    crack = marble_veins(size, 450, 0.006) * step(0.5, 1.4, noise(size, 455, 2, 2, 2.5))
    light = 0.52 + 0.05 * noise(size, 451, 3, 3, 1.8) + 0.03 * noise(size, 452, 40, 40, 1.4) + 0.02 * noise(size, 453, 200, 200, 1.0) - 0.22 * crack
    save('floor-concrete', slab_floor(size, 2, 8, toned(light, (0.30, 0.295, 0.285), (0.83, 0.82, 0.80)), (0.33, 0.32, 0.31), 2.0, 0.015), 78)

    # Asphalt, 3 m a picture
    size = 512
    stones = cells(size, 7000, 9)
    light = 0.40 + 0.16 * step(0.15, 0.5, 0.6 - stones[..., 0]) * (0.5 + 0.5 * noise(size, 460, 140, 140, 1)) + 0.03 * noise(size, 461, 4, 4, 2)
    save('floor-asphalt', toned(light, (0.09, 0.093, 0.10), (0.52, 0.52, 0.53)), 78)

    # Granite pavers 0.4 x 0.8 m in running bond, 3.2 m a picture
    size = 1024
    speck = 0.62 + 0.10 * noise(size, 470, 170, 170, 0.9) + 0.03 * noise(size, 471, 6, 6, 2)
    granite = toned(speck, (0.32, 0.31, 0.30), (0.83, 0.81, 0.78))
    pave = np.zeros_like(granite)
    roll = np.random.default_rng(4)
    for row in range(8):
        for column in range(4):
            x0, y0 = column * 256 + (row % 2) * 128, row * 128
            a, b = roll.integers(0, size - 128), roll.integers(0, size - 256)
            piece = granite[a:a + 128, b:b + 256] * (1 + roll.normal(0, 0.045))
            distance = np.minimum(np.minimum.outer(np.minimum(np.arange(128), 127 - np.arange(128)), np.full(256, 999)), np.minimum(np.arange(256), 255 - np.arange(256))[None, :])
            piece = piece * (0.5 + 0.5 * step(0.5, 3.2, distance.astype('f4')))[..., None]
            pave[y0:y0 + 128, (np.arange(256) + x0) % size] = piece
    save('floor-paving', pave, 76)

    # Lawn, 4 m a picture: thousands of single blades
    lawn = toned(0.5 + 0.12 * noise(size, 480, 5, 5, 2) + 0.10 * noise(size, 481, 90, 90, 1.2), (0.17, 0.25, 0.08), (0.44, 0.56, 0.24)).copy()
    roll = np.random.default_rng(6)
    for _ in range(26000):
        x, y, lean, length = roll.integers(0, size), roll.integers(0, size), roll.normal(0, 5), roll.integers(7, 17)
        tone = roll.random()
        colour = (0.24 + 0.36 * tone, 0.36 + 0.34 * tone, 0.12 + 0.17 * tone)
        for ox in ((0, -size) if x > size - 20 else (0,)):
            for oy in ((0, size) if y < 20 else (0,)):
                cv2.line(lawn, (int(x + ox), int(y + oy)), (int(x + ox + lean), int(y + oy - length)), colour, 1, cv2.LINE_AA)
    save('floor-grass', lawn, 74)

    # Hardwood deck, 0.14 m boards, 2.2 m a picture
    size = 512
    deck = np.zeros((size, size, 3), 'f4')
    roll = np.random.default_rng(8)
    boards = [wood(512, 500 + i * 10, 2.5) for i in range(3)]
    for row in range(16):
        a = roll.integers(0, 512 - 40)
        piece = cv2.resize(np.roll(boards[row % 3][a:a + 40], roll.integers(512), 1), (size, 32), interpolation=cv2.INTER_AREA)
        piece = toned(piece * 0.9 + 0.12 + roll.normal(0, 0.05), (0.22, 0.13, 0.075), (0.72, 0.52, 0.35))
        piece[:2] *= 0.3
        piece[-1:] *= 0.6
        deck[row * 32:(row + 1) * 32] = piece
    save('floor-deck', deck, 80)


grains()
floors()
