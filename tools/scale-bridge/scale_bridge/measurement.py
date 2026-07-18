"""Normalized measurements emitted by supported Bluetooth scale profiles."""

from __future__ import annotations

from dataclasses import dataclass, replace
from datetime import datetime
from time import monotonic


@dataclass(frozen=True)
class ScaleMeasurement:
    """A scale reading normalized for the Heartbeat API."""

    weight_grams: int | None
    impedance_ohm: int | None
    stabilized: bool
    has_impedance: bool
    unit_is_lbs: bool
    raw_hex: str
    protocol: str
    measured_at: datetime | None = None
    server_decodes_raw: bool = False
    body_fat_percentage: float | None = None
    user_id: int | None = None

    def is_publishable(self) -> bool:
        """Only publish stabilized, non-zero readings with a weight."""
        return self.stabilized and self.weight_grams is not None and self.weight_grams > 0

    def api_payload(self) -> dict[str, object]:
        """Return only fields accepted by the scale-readings API."""
        if self.server_decodes_raw:
            return {"raw_hex": self.raw_hex}

        if self.weight_grams is None:
            raise ValueError("A normalized scale measurement requires a weight before publishing.")

        payload: dict[str, object] = {
            "weight_g": self.weight_grams,
            "stabilized": self.stabilized,
        }

        if self.impedance_ohm is not None:
            payload["impedance_ohm"] = self.impedance_ohm

        if self.measured_at is not None:
            payload["measured_at"] = self.measured_at.isoformat()

        return payload

    def merged_with(self, other: ScaleMeasurement) -> ScaleMeasurement:
        """Merge packets belonging to one standard-profile measurement."""
        return replace(
            self,
            weight_grams=other.weight_grams if other.weight_grams is not None else self.weight_grams,
            impedance_ohm=other.impedance_ohm if other.impedance_ohm is not None else self.impedance_ohm,
            has_impedance=self.has_impedance or other.has_impedance,
            raw_hex=f"{self.raw_hex}:{other.raw_hex}",
            measured_at=self.measured_at or other.measured_at,
            body_fat_percentage=(
                other.body_fat_percentage
                if other.body_fat_percentage is not None
                else self.body_fat_percentage
            ),
            user_id=other.user_id if other.user_id is not None else self.user_id,
        )

    def publication_key(self) -> tuple[int | None, int | None, str]:
        """Identify repeated notifications while allowing later identical weigh-ins."""
        return (self.weight_grams, self.impedance_ohm, self.protocol)


class StandardMeasurementCollector:
    """Combine Weight and Body Composition packets emitted for one weigh-in."""

    def __init__(self, merge_window_seconds: float = 30.0) -> None:
        self._merge_window_seconds = merge_window_seconds
        self._pending: ScaleMeasurement | None = None
        self._updated_at = 0.0

    def add(self, measurement: ScaleMeasurement) -> ScaleMeasurement | None:
        now = monotonic()

        if self._pending is None or now - self._updated_at > self._merge_window_seconds:
            self._pending = measurement
        elif self._same_measurement(self._pending, measurement):
            self._pending = self._pending.merged_with(measurement)
        else:
            self._pending = measurement

        self._updated_at = now

        if not self._pending.is_publishable():
            return None

        return self._pending

    @staticmethod
    def _same_measurement(first: ScaleMeasurement, second: ScaleMeasurement) -> bool:
        if first.user_id is not None and second.user_id is not None and first.user_id != second.user_id:
            return False

        if first.measured_at is not None and second.measured_at is not None:
            if abs((first.measured_at - second.measured_at).total_seconds()) > 2:
                return False

        if first.weight_grams is not None and second.weight_grams is not None:
            return first.weight_grams == second.weight_grams

        return True


class PublicationGuard:
    """Suppress rapid duplicate BLE notifications without blocking future weigh-ins."""

    def __init__(self, duplicate_window_seconds: float = 10.0) -> None:
        self._duplicate_window_seconds = duplicate_window_seconds
        self._published_at: dict[tuple[int | None, int | None, str], float] = {}

    def is_duplicate(self, measurement: ScaleMeasurement) -> bool:
        key = measurement.publication_key()
        now = monotonic()
        previous = self._published_at.get(key)

        return previous is not None and now - previous < self._duplicate_window_seconds

    def mark_published(self, measurement: ScaleMeasurement) -> None:
        self._published_at[measurement.publication_key()] = monotonic()
