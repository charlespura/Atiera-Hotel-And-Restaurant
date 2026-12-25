# Live Office

`/shared/executive/live-office` (permission `executive.dashboard.view`) shows the whole hotel in 3D: every employee is a
person who does what they really do in the system. This guide says how it works and where to change it.

## What people see

| On the floor | Where it comes from |
|---|---|
| Who is there | Today's attendance, breaks, approved leave and open sessions (`LiveOffice::staff()`) |
| **LIVE** scenes | New rows of the audit trail, each turned into a scene (`LiveOffice::scene()`) |
| **VIEWING** | The page a person has open for 12 seconds or more (`Presence`) |
| **DEMO** scenes, **STORY** and the tour | Samples in `live-office.js`; they never write anything |
| Windows of the hotel wing | `hotel_rooms`: lit = a guest stays there, bed sheets = to be cleaned, shutter = out of order |
| Tables | `rest_tables` with an open order in `rest_orders` |
| Cars in the garage | `fleet_vehicles`: a car on a trip is not in its place |
| How full the shelves are | Items at or under their reorder level |
| Sun and lamps | The time in Manila. The Day shift button previews sunset and night |
| Christmas tree and parols | November 1 to January 6 |

Rooms, tables, cars and stock are states only (`App\Shared\Executive\FloorBoard`): no guest names, no amounts. They come
with the first load and then every fifth poll (`?floor=1`). A part that cannot be read is left empty and logged.

## It only runs on its own page

three.js and all 3D code are in the chunk of this one page. No other page imports them
(`tests/js/live-office.test.cjs` checks it). Leaving the page stops the drawing, closes the feed and frees the graphics
memory. While the tab is hidden or the view is scrolled away, nothing is drawn.

## Files

`resources/js/lib/live-office.js` is what people *do*: walking, jobs and their priority, demo scenes, stories, live
events, the panel. `resources/js/lib/live-office/` is what the place *looks* like:

| File | What it holds |
|---|---|
| `floor-plan.js` | Rooms, doors, the street, and the walking grid with its path finding |
| `rooms.js` | Furnishes each room and says where people sit, stand and work (`addHome`, `addSpot`) |
| `furniture.js`, `vehicles.js`, `outdoors.js` | The pieces: chairs, desks, stoves, cars, palms, the hotel wing |
| `kit.js` | The modelling kit. Every piece of a room lands in one mesh, so a room is one draw call |
| `finish.js` | How surfaces look: wood, marble, cloth, lamps, people. Walls in front of the camera are cut low here |
| `site.js`, `building.js` | Walls and doors; puts everything together |
| `floors.js`, `surfaces.js`, `surfaces/` | Floor coverings and grains |
| `daylight.js`, `halos.js`, `mirror.js` | Sun and sky by the hour, glow of the lamps, reflections in the marble |
| `crowd.js`, `crew.js`, `models/` | The people, what they wear and what they carry |
| `traffic.js` | Fleet cars that leave and come back, and cars on the street |
| `stage.js`, `labels.js` | Camera, quality levels, signs and speech bubbles |

`app/Shared/Executive/LiveOffice.php` is the feed. Spots have the same names on both sides: a scene with
`'spot' => 'cabinet'` sends the person to the `cabinet` spot of that room in `rooms.js`.

## Phones and weak computers

`stage.js` picks a lighter version by itself (fewer triangles, smaller pictures, no reflections, fewer shadow updates,
30 frames a second while nobody moves the view), and steps down further when a device cannot keep up. To try one by
hand, run `localStorage.setItem('lo-quality', 'light')` (or `'full'`) in the browser console and reload.

## Changing things

- **Move or add furniture:** `rooms.js`. `stand()` puts a piece down and blocks it for walking.
- **Another outfit for a role:** `outfitFor()` in `crew.js`.
- **A new department page:** nothing to do here; its audit rows are placed by `LiveOffice::scene()`.
- **Text:** through `t()`, with its Filipino in `lang/fil.json`. Speech bubbles of the demo scenes stay as they are.

## Where the files come from

`tools/live-office/` makes everything in `models/` and `surfaces/`. It is only needed to change them.

- `make_surfaces.py` paints the floors and grains. `make_light.py` makes the light every surface reflects from a CC0
  panorama.
- `extract_people.py` and `pack_people.py` make the people and their movements from the Microsoft Rocketbox library
  (MIT). `people.json` says which person and movement each file is.

`models/LICENSE.md` and `surfaces/LICENSE.md` have the licences.
