/**
 * Text on top of the 3D view: room signs, name tags and speech bubbles. Plain HTML that follows a point in the
 * scene. Bubbles stay inside the stage, so nobody's words are cut off at the edge of a phone.
 */
import * as THREE from 'three';

const point = new THREE.Vector3();

export function createLabels(host) {
    const layer = document.createElement('div');
    layer.className = 'lo-labels';
    host.appendChild(layer);
    const shown = new Set();

    return {
        layer,
        /**
         * `place(point)` puts the point of the label in `point`, the bottom middle of the text. `inside` keeps it
         * within the stage.
         */
        create(element, place, { inside = false } = {}) {
            element.style.position = 'absolute';
            element.style.left = '0';
            element.style.top = '0';
            return { element, place, inside, drawn: '', depth: 0, width: 0 };
        },
        show(label) {
            if (shown.has(label)) return;
            shown.add(label);
            label.drawn = '';
            label.width = 0;
            layer.appendChild(label.element);
        },
        hide(label) {
            if (!shown.delete(label)) return;
            label.element.remove();
        },
        /** The text changed: measure it again before the next frame. */
        changed(label) {
            label.width = 0;
        },
        draw(camera, width, height) {
            const list = [...shown];
            for (const label of list) {
                label.place(point);
                label.depth = point.distanceToSquared(camera.position);
                point.project(camera);
                const seen =
                    point.z > -1 &&
                    point.z < 1 &&
                    Math.abs(point.x) < 1.25 &&
                    Math.abs(point.y) < 1.3;
                let x = (point.x * 0.5 + 0.5) * width;
                let y = (-point.y * 0.5 + 0.5) * height;
                if (seen && label.inside) {
                    if (!label.width) {
                        label.width = label.element.offsetWidth || 1;
                        label.height = label.element.offsetHeight;
                    }
                    const half = label.width / 2 + 6;
                    x = Math.min(Math.max(x, half), width - half);
                    y = Math.max(y, label.height + 6);
                }
                // Whole pixels, and only when something moved: writing styles costs more than the maths
                const drawn = seen ? `${Math.round(x)},${Math.round(y)}` : '-';
                if (drawn === label.drawn) continue;
                const { style } = label.element;
                if (seen !== (label.drawn !== '-') || !label.drawn) {
                    style.visibility = seen ? '' : 'hidden';
                }
                if (seen) {
                    style.transform = `translate(${Math.round(x)}px, ${Math.round(y)}px) translate(-50%, -100%)`;
                }
                label.drawn = drawn;
            }
            // Nearer labels lie on top
            list.sort((a, b) => b.depth - a.depth).forEach((label, i) => {
                if (label.order === i) return;
                label.order = i;
                label.element.style.zIndex = String(i);
            });
        },
        dispose() {
            layer.remove();
        },
    };
}
