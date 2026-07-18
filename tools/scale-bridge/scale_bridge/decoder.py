"""Mi BCS2 13-byte payload helpers.

The server (Laravel) is the authoritative decoder, but the sidecar runs the
same logic locally so it can skip non-stabilized readings without round-trips.
"""

from __future__ import annotations

from .measurement import ScaleMeasurement


PAYLOAD_LENGTH = 13
FLAG_UNIT_LBS = 0x01
FLAG_UNIT_JIN = 0x10
FLAG_HAS_IMPEDANCE = 0x02
FLAG_STABILIZED = 0x20
FLAG_REMOVED = 0x80


class MiBcs2Reading(ScaleMeasurement):
    """A Xiaomi Mi BCS2 measurement decoded from its custom wire format."""


def decode(payload: bytes) -> MiBcs2Reading:
    if len(payload) != PAYLOAD_LENGTH:
        raise ValueError(f"Mi BCS2 payload must be {PAYLOAD_LENGTH} bytes, got {len(payload)}.")

    ctrl0 = payload[0]
    ctrl1 = payload[1]

    unit_is_lbs = bool(ctrl0 & FLAG_UNIT_LBS)
    unit_is_jin = bool(ctrl0 & FLAG_UNIT_JIN)
    stabilized = bool(ctrl1 & FLAG_STABILIZED)
    has_impedance = bool(ctrl1 & FLAG_HAS_IMPEDANCE)
    removed = bool(ctrl1 & FLAG_REMOVED)

    impedance_raw = int.from_bytes(payload[9:11], "little")
    weight_raw = int.from_bytes(payload[11:13], "little")

    if unit_is_lbs:
        weight_grams = round((weight_raw / 100.0) * 453.59237)
    elif unit_is_jin:
        weight_grams = round((weight_raw / 100.0) * 500.0)
    else:
        weight_grams = round((weight_raw / 200.0) * 1000.0)

    if removed:
        weight_grams = 0

    return MiBcs2Reading(
        weight_grams=int(weight_grams),
        impedance_ohm=impedance_raw if (has_impedance and impedance_raw > 0) else None,
        stabilized=stabilized,
        has_impedance=has_impedance,
        unit_is_lbs=unit_is_lbs,
        raw_hex=payload.hex(),
        protocol="mi-bcs2",
        server_decodes_raw=True,
    )
