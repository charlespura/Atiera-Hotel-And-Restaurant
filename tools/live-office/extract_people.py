"""Step 1 of the Live Office people: read the Rocketbox FBX files with Blender.

    python3 extract_people.py <Microsoft-Rocketbox folder> <work folder>

Needs `pip install bpy numpy`. For every person in people.json it writes the mesh, its skin weights and rest pose
(<key>.npz), and for every movement the turn of each bone over time (motion-m.npz, motion-f.npz). Step 2 is
pack_people.mjs. All positions are metres, y up, facing +z, the way three.js wants them.
"""

import json
import os
import sys

import bpy
import numpy as np
from mathutils import Matrix, Quaternion

ROCKETBOX, WORK = sys.argv[1], sys.argv[2]
HERE = os.path.dirname(os.path.abspath(__file__))
CAST = json.load(open(os.path.join(HERE, 'people.json')))
BONES = CAST['bones']  # the ones the page keeps; the others follow the nearest kept parent
TO_THREE = Matrix(((1, 0, 0), (0, 0, 1), (0, -1, 0)))  # Blender z-up, facing -y  =>  y-up, facing +z


def load(path):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    bpy.ops.wm.fbx_import(filepath=path)
    return next(o for o in bpy.data.objects if o.type == 'ARMATURE')


def turn_and_place(matrix):
    """World matrix of a bone => (quaternion, position) in the page's axes, without the FBX centimetre scale."""
    turn = (TO_THREE @ matrix.to_3x3().normalized()).to_quaternion()
    return turn, TO_THREE @ matrix.translation


def rest_pose(armature):
    pose = {}
    for bone in armature.data.bones:
        pose[bone.name] = turn_and_place(armature.matrix_world @ bone.matrix_local)
    return pose


def kept(bone):
    while bone.name.replace('Bip01 ', '') not in BONES:
        bone = bone.parent
    return BONES.index(bone.name.replace('Bip01 ', ''))


def relaxed_fingers(clip):
    """Finger turns against the hand while someone just stands there, so nobody walks around with flat hands."""
    armature = load(clip)
    bpy.context.scene.frame_set(20)
    fingers = {}
    for bone in armature.pose.bones:
        if 'Finger' not in bone.name or bone.name.endswith('Nub'):
            continue
        side = 'Bip01 L Hand' if ' L ' in bone.name else 'Bip01 R Hand'
        hand = turn_and_place(armature.matrix_world @ armature.pose.bones[side].matrix)[0]
        own = turn_and_place(armature.matrix_world @ bone.matrix)[0]
        fingers[bone.name] = hand.inverted() @ own
    return fingers


def person(key, entry, fingers):
    folder = os.path.join(ROCKETBOX, 'Assets/Avatars', entry['from'])
    name = os.path.basename(entry['from'])
    armature = load(os.path.join(folder, 'Export', name + '.fbx'))
    rest = rest_pose(armature)
    posed = {}
    for bone in armature.data.bones:  # parents come first
        turn, place = rest[bone.name]
        if bone.name in fingers:
            parent = bone.parent
            hand = 'Bip01 L Hand' if ' L ' in bone.name else 'Bip01 R Hand'
            offset = rest[parent.name][0].inverted() @ (place - rest[parent.name][1])
            place = posed[parent.name][1] + posed[parent.name][0] @ offset
            turn = rest[hand][0] @ fingers[bone.name]
        posed[bone.name] = (turn, place)
    moves = {}
    for bone in armature.data.bones:
        before, after = rest[bone.name], posed[bone.name]
        moves[bone.name] = (after[0] @ before[0].inverted(), before[1], after[1])
    group_of = {bone.name: kept(bone) for bone in armature.data.bones}

    points, normals, uvs, parts, bones, weights, faces = [], [], [], [], [], [], []
    seen = {}
    materials = []
    for mesh in [o for o in bpy.data.objects if o.type == 'MESH']:
        world = mesh.matrix_world
        data = mesh.data
        data.calc_loop_triangles()
        uv = data.uv_layers.active.data
        names = {g.index: g.name for g in mesh.vertex_groups}
        spin = world.to_3x3().normalized()
        skinned = []
        for vertex in data.vertices:
            place = TO_THREE @ (world @ vertex.co)
            pairs = [(names[g.group], g.weight) for g in vertex.groups if names.get(g.group) in moves and g.weight > 0]
            total = sum(w for _, w in pairs) or 1
            moved = sum(((moves[n][0] @ (place - moves[n][1]) + moves[n][2]) * (w / total) for n, w in pairs), place * 0)
            merged = {}
            for n, w in pairs:
                merged[group_of[n]] = merged.get(group_of[n], 0) + w / total
            top = sorted(merged.items(), key=lambda item: -item[1])[:4]
            whole = sum(w for _, w in top)
            top = [(b, w / whole) for b, w in top] + [(0, 0)] * (4 - len(top))
            skinned.append((moved, top, pairs))
        for triangle in data.loop_triangles:
            slot = data.materials[triangle.material_index].name
            if slot not in materials:
                materials.append(slot)
            corner = []
            for loop in triangle.loops:
                index = data.loops[loop].vertex_index
                normal = TO_THREE @ (spin @ data.corner_normals[loop].vector)
                moved, top, pairs = skinned[index]
                u, v = uv[loop].uv
                tag = (mesh.name, index, round(u, 4), round(v, 4), slot, tuple(round(n, 1) for n in normal))
                if tag not in seen:
                    seen[tag] = len(points)
                    points.append(moved[:])
                    normals.append(normal[:])
                    uvs.append((u, v))
                    parts.append(materials.index(slot))
                    bones.append([b for b, _ in top])
                    weights.append([w for _, w in top])
                corner.append(seen[tag])
            faces.append(corner)
    kept_rest = [rest['Bip01 ' + b] for b in BONES]
    np.savez(
        os.path.join(WORK, key + '.npz'),
        points=np.array(points, 'f4'), normals=np.array(normals, 'f4'), uvs=np.array(uvs, 'f4'),
        parts=np.array(parts, 'u1'), bones=np.array(bones, 'u1'), weights=np.array(weights, 'f4'),
        faces=np.array(faces, 'u4'), materials=np.array(materials),
        rest_turn=np.array([[q.x, q.y, q.z, q.w] for q, _ in kept_rest], 'f4'),
        rest_place=np.array([p[:] for _, p in kept_rest], 'f4'),
    )
    print(key, len(points), 'points', len(faces), 'triangles', materials)


def find_clip(name):
    for folder in ('all_animations_max_motextr_static', 'all_animations_max_motextr_xy'):
        path = os.path.join(ROCKETBOX, 'Assets/Animations', folder, name + '.max.fbx')
        if os.path.exists(path):
            return path
    raise SystemExit('missing movement ' + name)


def motion(sex):
    out = {}
    for key, clip in CAST['motions'].items():
        source, start, length, fps, loop = clip.get(sex, clip['m'])
        armature = load(find_clip(sex + '_' + source))
        action = bpy.data.actions[0]
        first, last = action.frame_range
        blend = 12 if loop == 'mix' else 0
        count = max(2, round(length / 30 * fps))
        extra = round(blend / 30 * fps)
        turns, places = [], []
        for i in range(count + extra):
            frame = first + start + i * 30 / fps
            whole = int(frame)
            bpy.context.scene.frame_set(min(whole, int(last)), subframe=frame - whole if whole < last else 0)
            pose = [turn_and_place(armature.matrix_world @ armature.pose.bones['Bip01 ' + b].matrix) for b in BONES]
            turns.append([[q.x, q.y, q.z, q.w] for q, _ in pose])
            places.append(pose[0][1][:])
        turns, places = np.array(turns, 'f8'), np.array(places, 'f8')
        for f in range(1, len(turns)):  # the short way round between frames
            flip = (turns[f] * turns[f - 1]).sum(-1) < 0
            turns[f][flip] *= -1
        travel = np.zeros(3)
        if loop == 'walk':
            # Walking on the spot: take the steady travel out, keep the sway, and remember how far a cycle goes
            travel = places[-1] - places[0]
            steps = np.linspace(0, 1, len(places))[:, None]
            places = places - steps * travel * np.array([1, 0, 1])
            turns, places = turns[:-1], places[:-1]
        if extra:  # melt the end into the start, so the loop has no jump
            for i in range(extra):
                t = (i + 1) / (extra + 1)
                other = turns[count + i]
                same = np.sign((other * turns[i]).sum(-1, keepdims=True))
                turns[i] = turns[i] * t + other * same * (1 - t)
                places[i] = places[i] * t + places[count + i] * (1 - t)
            turns, places = turns[:count], places[:count]
        turns /= np.linalg.norm(turns, axis=-1, keepdims=True)
        middle = places.mean(0) if loop != 'once' else places[0]
        places = places - np.array([middle[0], 0, middle[2]])
        out[key + '_turns'] = turns.astype('f4')
        out[key + '_places'] = places.astype('f4')
        out[key + '_info'] = np.array([fps, float(np.hypot(travel[0], travel[2])), loop != 'once'], 'f4')
        print(sex, key, source, turns.shape, 'travel %.2f' % np.hypot(travel[0], travel[2]), 'hip %.2f' % places[:, 1].mean())
    rest = rest_pose(load(os.path.join(ROCKETBOX, 'Assets/Avatars', CAST['hips'][sex])))
    out['hip'] = np.array([rest['Bip01 Pelvis'][1].y], 'f4')
    np.savez(os.path.join(WORK, 'motion-' + sex + '.npz'), **out)


os.makedirs(WORK, exist_ok=True)
only = sys.argv[3:]
for sex in 'mf':
    if not only or 'motion' in only:
        motion(sex)
    fingers = relaxed_fingers(find_clip(sex + '_idle_neutral_01'))
    for key, entry in CAST['people'].items():
        if key.startswith(sex + '-') and (not only or key in only):
            person(key, entry, fingers)
