"""Build web/public/maps/peninsular-malaysia.json from Natural Earth.

Source: Natural Earth 1:10m admin-1 states and provinces (public domain),
https://github.com/nvkelso/natural-earth-vector/blob/master/geojson/ne_10m_admin_1_states_provinces.geojson

Keeps the Peninsular Malaysia states, names them the way the licence data
does (upper case), merges Kuala Lumpur and Putrajaya into WILAYAH PERSEKUTUAN,
simplifies the outlines and rounds coordinates. Sabah, Sarawak and Labuan are
left out: there are no licences for them in the data.

Usage: python web/scripts/make-malaysia-map.py <ne_10m_admin_1_states_provinces.geojson>
"""

import json
import pathlib
import sys

NAMES = {
    'Johor': 'JOHOR', 'Kedah': 'KEDAH', 'Kelantan': 'KELANTAN', 'Melaka': 'MELAKA',
    'Negeri Sembilan': 'NEGERI SEMBILAN', 'Pahang': 'PAHANG', 'Perak': 'PERAK',
    'Perlis': 'PERLIS', 'Pulau Pinang': 'PULAU PINANG', 'Selangor': 'SELANGOR',
    'Terengganu': 'TERENGGANU',
    'Kuala Lumpur': 'WILAYAH PERSEKUTUAN', 'Putrajaya': 'WILAYAH PERSEKUTUAN',
}
TOLERANCE = 0.004  # degrees, about 400 m
DIGITS = 3


def simplify(points, tolerance):
    """Douglas-Peucker on one ring."""
    if len(points) < 3:
        return points
    (x1, y1), (x2, y2) = points[0], points[-1]
    dx, dy = x2 - x1, y2 - y1
    length = (dx * dx + dy * dy) ** 0.5
    best, index = 0.0, 0
    for i in range(1, len(points) - 1):
        px, py = points[i]
        if length == 0:
            d = ((px - x1) ** 2 + (py - y1) ** 2) ** 0.5
        else:
            d = abs(dy * px - dx * py + x2 * y1 - y2 * x1) / length
        if d > best:
            best, index = d, i
    if best <= tolerance:
        return [points[0], points[-1]]
    return simplify(points[: index + 1], tolerance)[:-1] + simplify(points[index:], tolerance)


def ring(points):
    # Split the closed ring in two so the end points are not the same.
    mid = len(points) // 2
    out = simplify(points[: mid + 1], TOLERANCE)[:-1] + simplify(points[mid:], TOLERANCE)
    out = [[round(x, DIGITS), round(y, DIGITS)] for x, y in out]
    return out if len(out) >= 4 else None


def polygons(geometry):
    coords = geometry['coordinates']
    return [coords] if geometry['type'] == 'Polygon' else coords


def main(source):
    data = json.loads(pathlib.Path(source).read_text(encoding='utf-8'))
    merged = {}
    for feature in data['features']:
        props = feature['properties']
        name = NAMES.get(props.get('name'))
        if props.get('adm0_a3') != 'MYS' or name is None:
            continue
        for polygon in polygons(feature['geometry']):
            rings = [r for r in (ring(r) for r in polygon) if r]
            if rings:
                merged.setdefault(name, []).append(rings)

    features = [
        {'type': 'Feature', 'properties': {'name': name}, 'geometry': {'type': 'MultiPolygon', 'coordinates': polys}}
        for name, polys in sorted(merged.items())
    ]
    out = pathlib.Path(__file__).resolve().parent.parent / 'public' / 'maps' / 'peninsular-malaysia.json'
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(json.dumps({'type': 'FeatureCollection', 'features': features}, separators=(',', ':')), encoding='utf-8')
    print(f'{out}: {len(features)} states, {out.stat().st_size // 1024} KB')


if __name__ == '__main__':
    main(sys.argv[1])
