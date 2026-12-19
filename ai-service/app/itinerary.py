import math

import numpy as np
from sklearn.cluster import KMeans

from app.schemas import ItineraryAttraction
import math

import numpy as np
from sklearn.cluster import KMeans

from app.schemas import ItineraryAttraction, ItineraryDay, ItineraryResponse

EARTH_RADIUS_KM = 6371.0

def rebalance(
    groups: list[list[ItineraryAttraction]],
    points: dict[int, np.ndarray],
    max_per_day: int,
) -> None:
    """Moves stops out of days that are over the limit, in place.

    K-means groups by location only, so one day can end up with many more stops than the rest.
    The stop farthest from the centre of an over-full day moves to the nearest day that still
    has room, so days stay geographic but no day exceeds the limit (the traveler's pace).
    """

    def centre(group: list[ItineraryAttraction]) -> np.ndarray:
        return np.mean([points[a.id] for a in group], axis=0)

    while True:
        too_full = [g for g in groups if len(g) > max_per_day]
        if not too_full:
            return

        source = max(too_full, key=len)
        source_centre = centre(source)
        mover = max(source, key=lambda a: float(np.linalg.norm(points[a.id] - source_centre)))

        with_room = [g for g in groups if g is not source and len(g) < max_per_day]
        if not with_room:
            return  # the limit is too small for this many days; keep what we have

        target = min(with_room, key=lambda g: float(np.linalg.norm(points[mover.id] - centre(g))))
        source.remove(mover)
        target.append(mover)


def cluster_into_days(
    attractions: list[ItineraryAttraction], num_days: int, max_per_day: int | None = None
) -> list[list[ItineraryAttraction]]:
    if not attractions:
        return []

    k = min(num_days, len(attractions))

    mean_lat = sum(a.latitude for a in attractions) / len(attractions)
    lon_scale = math.cos(math.radians(mean_lat))
    points = np.array([[a.latitude, a.longitude * lon_scale] for a in attractions])

    model = KMeans(n_clusters=k, n_init=10, random_state=0).fit(points)

    groups: list[list[ItineraryAttraction]] = [[] for _ in range(k)]
    for attraction, label in zip(attractions, model.labels_):
        groups[label].append(attraction)

    if max_per_day is not None:
        rebalance(groups, {a.id: p for a, p in zip(attractions, points)}, max_per_day)

    groups.sort(key=lambda group: min(a.id for a in group))
    return groups

def distance_km(lat1: float, lon1: float, lat2: float, lon2: float) -> float:
    phi1, phi2 = math.radians(lat1), math.radians(lat2)
    d_phi = phi2 - phi1
    d_lambda = math.radians(lon2 - lon1)

    h = math.sin(d_phi / 2) ** 2 + math.cos(phi1) * math.cos(phi2) * math.sin(d_lambda / 2) ** 2
    return 2 * EARTH_RADIUS_KM * math.asin(math.sqrt(h))


def route_length_km(stops: list[ItineraryAttraction]) -> float:
    return sum(
        distance_km(a.latitude, a.longitude, b.latitude, b.longitude)
        for a, b in zip(stops, stops[1:])
    )


def order_stops(stops: list[ItineraryAttraction]) -> list[ItineraryAttraction]:
    if len(stops) <= 1:
        return list(stops)

    mean_lat = sum(s.latitude for s in stops) / len(stops)
    mean_lon = sum(s.longitude for s in stops) / len(stops)

    remaining = sorted(stops, key=lambda s: s.id)
    start = max(
        remaining,
        key=lambda s: distance_km(s.latitude, s.longitude, mean_lat, mean_lon),
    )

    route = [start]
    remaining.remove(start)
    while remaining:
        last = route[-1]
        nearest = min(
            remaining,
            key=lambda s: distance_km(last.latitude, last.longitude, s.latitude, s.longitude),
        )
        route.append(nearest)
        remaining.remove(nearest)

    return route

def split_into_blocks(
    stops: list[ItineraryAttraction],
) -> tuple[list[ItineraryAttraction], list[ItineraryAttraction], list[ItineraryAttraction]]:
    base, extra = divmod(len(stops), 3)
    sizes = [base + (1 if i < extra else 0) for i in range(3)]

    end_morning = sizes[0]
    end_afternoon = sizes[0] + sizes[1]
    return stops[:end_morning], stops[end_morning:end_afternoon], stops[end_afternoon:]


def build_itinerary(
    attractions: list[ItineraryAttraction], num_days: int, max_per_day: int | None = None
) -> ItineraryResponse:
    days = []
    for number, group in enumerate(cluster_into_days(attractions, num_days, max_per_day), start=1):
        ordered = order_stops(group)
        morning, afternoon, evening = split_into_blocks(ordered)
        days.append(
            ItineraryDay(
                day=number,
                morning=morning,
                afternoon=afternoon,
                evening=evening,
                distance_km=round(route_length_km(ordered), 2),
            )
        )
    return ItineraryResponse(days=days)