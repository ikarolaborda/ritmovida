"""Golden-vector tests for Bluetooth SIG scale profiles."""

from __future__ import annotations

from datetime import datetime

import pytest

from scale_bridge.measurement import StandardMeasurementCollector
from scale_bridge.standard import (
    build_user_consent_payload,
    decode_standard_body_composition,
    decode_standard_weight,
)


def test_decodes_standard_weight_in_kilograms() -> None:
    reading = decode_standard_weight(bytes((0x00, 0x98, 0x3A)))

    assert reading.weight_grams == 75_000
    assert reading.impedance_ohm is None
    assert reading.stabilized is True
    assert reading.protocol == "bluetooth-standard"
    assert reading.server_decodes_raw is False
    assert reading.is_publishable() is True


def test_decodes_standard_weight_in_pounds() -> None:
    reading = decode_standard_weight(bytes((0x01, 0x74, 0x40)))

    assert reading.weight_grams == 74_843
    assert reading.unit_is_lbs is True


def test_decodes_standard_weight_optional_fields() -> None:
    payload = bytes(
        (
            0x0E,
            0x98,
            0x3A,
            0xEA,
            0x07,
            0x07,
            0x12,
            0x0B,
            0x14,
            0x1E,
            0x03,
            0xE6,
            0x00,
            0xD6,
            0x06,
        )
    )

    reading = decode_standard_weight(payload)

    assert reading.measured_at is not None
    assert reading.measured_at.replace(tzinfo=None) == datetime(2026, 7, 18, 11, 20, 30)
    assert reading.user_id == 3


def test_rejects_unsuccessful_or_truncated_standard_weight() -> None:
    with pytest.raises(ValueError, match="unsuccessful"):
        decode_standard_weight(bytes((0x00, 0xFF, 0xFF)))

    with pytest.raises(ValueError, match="weight"):
        decode_standard_weight(bytes((0x00, 0x01)))


def test_decodes_standard_body_composition_with_weight_and_impedance() -> None:
    # SI units, 18.5% body fat, 500.0 ohm, 75 kg.
    payload = bytes((0x00, 0x06, 0xB9, 0x00, 0x88, 0x13, 0x98, 0x3A))

    reading = decode_standard_body_composition(payload)

    assert reading.weight_grams == 75_000
    assert reading.impedance_ohm == 500
    assert reading.body_fat_percentage == 18.5
    assert reading.has_impedance is True
    assert reading.is_publishable() is True


def test_decodes_standard_body_composition_after_all_optional_fields() -> None:
    payload = bytes(
        (
            0xFE,
            0x0F,
            0xB9,
            0x00,
            0xEA,
            0x07,
            0x07,
            0x12,
            0x0B,
            0x14,
            0x1E,
            0x03,
            0x64,
            0x00,
            0xC8,
            0x00,
            0x2C,
            0x01,
            0x90,
            0x01,
            0xF4,
            0x01,
            0x58,
            0x02,
            0x88,
            0x13,
            0x98,
            0x3A,
            0xD6,
            0x06,
        )
    )

    reading = decode_standard_body_composition(payload)

    assert reading.weight_grams == 75_000
    assert reading.impedance_ohm == 500
    assert reading.user_id == 3
    assert reading.measured_at is not None
    assert reading.measured_at.replace(tzinfo=None) == datetime(2026, 7, 18, 11, 20, 30)


def test_decodes_standard_body_composition_without_weight_as_partial() -> None:
    payload = bytes((0x00, 0x02, 0xB9, 0x00, 0x88, 0x13))

    reading = decode_standard_body_composition(payload)

    assert reading.weight_grams is None
    assert reading.impedance_ohm == 500
    assert reading.is_publishable() is False


def test_rejects_truncated_standard_body_composition() -> None:
    with pytest.raises(ValueError, match="impedance"):
        decode_standard_body_composition(bytes((0x00, 0x02, 0xB9, 0x00)))


def test_collector_merges_weight_and_composition_packets() -> None:
    collector = StandardMeasurementCollector()
    weight = decode_standard_weight(bytes((0x00, 0x98, 0x3A)))
    composition = decode_standard_body_composition(bytes((0x00, 0x02, 0xB9, 0x00, 0x88, 0x13)))

    first = collector.add(weight)
    merged = collector.add(composition)

    assert first is not None
    assert first.weight_grams == 75_000
    assert first.impedance_ohm is None
    assert merged is not None
    assert merged.weight_grams == 75_000
    assert merged.impedance_ohm == 500
    assert merged.measured_at == first.measured_at


def test_builds_existing_user_consent_command() -> None:
    assert build_user_consent_payload(user_id=3, consent_code=1234) == bytes((0x02, 0x03, 0xD2, 0x04))

    with pytest.raises(ValueError, match="user ID"):
        build_user_consent_payload(user_id=256, consent_code=1234)

    with pytest.raises(ValueError, match="consent code"):
        build_user_consent_payload(user_id=3, consent_code=10_000)
