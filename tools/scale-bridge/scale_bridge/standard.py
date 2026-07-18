"""Bluetooth SIG Weight Scale and Body Composition profile decoders."""

from __future__ import annotations

from datetime import datetime

from .measurement import ScaleMeasurement


WEIGHT_SCALE_SERVICE_UUID = "0000181d-0000-1000-8000-00805f9b34fb"
WEIGHT_MEASUREMENT_CHARACTERISTIC_UUID = "00002a9d-0000-1000-8000-00805f9b34fb"
BODY_COMPOSITION_SERVICE_UUID = "0000181b-0000-1000-8000-00805f9b34fb"
BODY_COMPOSITION_MEASUREMENT_CHARACTERISTIC_UUID = "00002a9c-0000-1000-8000-00805f9b34fb"
USER_DATA_SERVICE_UUID = "0000181c-0000-1000-8000-00805f9b34fb"
USER_CONTROL_POINT_CHARACTERISTIC_UUID = "00002a9f-0000-1000-8000-00805f9b34fb"

MEASUREMENT_UNSUCCESSFUL = 0xFFFF


class _PayloadReader:
    def __init__(self, payload: bytes, label: str) -> None:
        self.payload = payload
        self.label = label
        self.offset = 0

    def u8(self, field: str) -> int:
        self._require(1, field)
        value = self.payload[self.offset]
        self.offset += 1
        return value

    def u16le(self, field: str) -> int:
        self._require(2, field)
        value = int.from_bytes(self.payload[self.offset : self.offset + 2], "little")
        self.offset += 2
        return value

    def date_time(self) -> datetime:
        year = self.u16le("timestamp year")
        month = self.u8("timestamp month")
        day = self.u8("timestamp day")
        hour = self.u8("timestamp hour")
        minute = self.u8("timestamp minute")
        second = self.u8("timestamp second")

        try:
            return datetime(year, month, day, hour, minute, second).astimezone()
        except ValueError as exc:
            raise ValueError(f"Invalid {self.label} timestamp: {exc}.") from exc

    def _require(self, length: int, field: str) -> None:
        remaining = len(self.payload) - self.offset
        if remaining < length:
            raise ValueError(
                f"{self.label} payload ended while reading {field}: "
                f"needed {length} byte(s), got {remaining}."
            )


def decode_standard_weight(payload: bytes) -> ScaleMeasurement:
    """Decode GATT Weight Measurement (0x2A9D)."""
    reader = _PayloadReader(payload, "Weight Measurement")
    flags = reader.u8("flags")
    unit_is_lbs = bool(flags & 0x01)
    timestamp_present = bool(flags & 0x02)
    user_id_present = bool(flags & 0x04)
    bmi_and_height_present = bool(flags & 0x08)

    weight_raw = reader.u16le("weight")
    if weight_raw == MEASUREMENT_UNSUCCESSFUL:
        raise ValueError("Weight Measurement reports an unsuccessful measurement.")

    measured_at = reader.date_time() if timestamp_present else datetime.now().astimezone()
    user_id = reader.u8("user ID") if user_id_present else None

    if bmi_and_height_present:
        reader.u16le("BMI")
        reader.u16le("height")

    return ScaleMeasurement(
        weight_grams=_weight_grams(weight_raw, unit_is_lbs),
        impedance_ohm=None,
        stabilized=True,
        has_impedance=False,
        unit_is_lbs=unit_is_lbs,
        raw_hex=payload.hex(),
        protocol="bluetooth-standard",
        measured_at=measured_at,
        user_id=user_id,
    )


def decode_standard_body_composition(payload: bytes) -> ScaleMeasurement:
    """Decode GATT Body Composition Measurement (0x2A9C)."""
    reader = _PayloadReader(payload, "Body Composition Measurement")
    flags = reader.u16le("flags")
    unit_is_lbs = bool(flags & 0x0001)

    body_fat_raw = reader.u16le("body fat percentage")
    body_fat_percentage = None if body_fat_raw == MEASUREMENT_UNSUCCESSFUL else body_fat_raw / 10.0
    measured_at = reader.date_time() if flags & 0x0002 else datetime.now().astimezone()
    user_id = reader.u8("user ID") if flags & 0x0004 else None

    _skip_optional_u16(reader, flags, 0x0008, "basal metabolism")
    _skip_optional_u16(reader, flags, 0x0010, "muscle percentage")
    _skip_optional_u16(reader, flags, 0x0020, "muscle mass")
    _skip_optional_u16(reader, flags, 0x0040, "fat-free mass")
    _skip_optional_u16(reader, flags, 0x0080, "soft lean mass")
    _skip_optional_u16(reader, flags, 0x0100, "body water mass")

    impedance_raw = reader.u16le("impedance") if flags & 0x0200 else None
    weight_raw = reader.u16le("weight") if flags & 0x0400 else None
    _skip_optional_u16(reader, flags, 0x0800, "height")

    impedance_ohm = None
    if impedance_raw not in (None, 0, MEASUREMENT_UNSUCCESSFUL):
        impedance_ohm = _round_positive(impedance_raw / 10.0)

    weight_grams = None
    if weight_raw not in (None, MEASUREMENT_UNSUCCESSFUL):
        weight_grams = _weight_grams(weight_raw, unit_is_lbs)

    return ScaleMeasurement(
        weight_grams=weight_grams,
        impedance_ohm=impedance_ohm,
        stabilized=True,
        has_impedance=impedance_ohm is not None,
        unit_is_lbs=unit_is_lbs,
        raw_hex=payload.hex(),
        protocol="bluetooth-standard",
        measured_at=measured_at,
        body_fat_percentage=body_fat_percentage,
        user_id=user_id,
    )


def build_user_consent_payload(user_id: int, consent_code: int) -> bytes:
    """Build the User Data Service consent command for an existing scale user."""
    if not 0 <= user_id <= 0xFF:
        raise ValueError("Standard scale user ID must be between 0 and 255.")
    if not 0 <= consent_code <= 9999:
        raise ValueError("Standard scale consent code must be between 0 and 9999.")

    return bytes((0x02, user_id, consent_code & 0xFF, (consent_code >> 8) & 0xFF))


def _skip_optional_u16(reader: _PayloadReader, flags: int, flag: int, field: str) -> None:
    if flags & flag:
        reader.u16le(field)


def _weight_grams(raw: int, unit_is_lbs: bool) -> int:
    if unit_is_lbs:
        return _round_positive(raw * 0.01 * 453.59237)

    return raw * 5


def _round_positive(value: float) -> int:
    return int(value + 0.5)
