"""Golden-vector tests for the local Mi BCS2 decoder."""

from __future__ import annotations

import pytest

from scale_bridge.decoder import decode


def _payload(*values: int) -> bytes:
    assert len(values) == 13
    return bytes(values)


def test_decodes_stabilized_with_impedance() -> None:
    # 75 kg, 500 Ω, stabilized.
    payload = _payload(0x00, 0x22, 0xEA, 0x07, 0x05, 0x18, 0x0A, 0x1E, 0x00, 0xF4, 0x01, 0x98, 0x3A)

    reading = decode(payload)

    assert reading.weight_grams == 75_000
    assert reading.impedance_ohm == 500
    assert reading.stabilized is True
    assert reading.has_impedance is True
    assert reading.unit_is_lbs is False
    assert reading.is_publishable() is True


def test_decodes_stabilized_without_impedance() -> None:
    # 80 kg, no impedance.
    payload = _payload(0x00, 0x20, 0xEA, 0x07, 0x05, 0x18, 0x00, 0x00, 0x00, 0x00, 0x00, 0x80, 0x3E)

    reading = decode(payload)

    assert reading.weight_grams == 80_000
    assert reading.impedance_ohm is None
    assert reading.has_impedance is False


def test_decodes_pound_unit() -> None:
    # 165 lbs ≈ 74.84 kg.
    payload = _payload(0x01, 0x20, 0xEA, 0x07, 0x05, 0x19, 0x0A, 0x00, 0x00, 0x00, 0x00, 0x74, 0x40)

    reading = decode(payload)

    assert reading.weight_grams == 74_843
    assert reading.unit_is_lbs is True


def test_unstabilized_reading_is_not_publishable() -> None:
    payload = _payload(0x00, 0x00, 0xEA, 0x07, 0x05, 0x18, 0x00, 0x00, 0x00, 0x00, 0x00, 0x98, 0x3A)

    reading = decode(payload)

    assert reading.stabilized is False
    assert reading.is_publishable() is False


def test_removed_flag_zeroes_weight() -> None:
    payload = _payload(0x00, 0x80, 0xEA, 0x07, 0x05, 0x18, 0x00, 0x00, 0x00, 0x00, 0x00, 0x98, 0x3A)

    reading = decode(payload)

    assert reading.weight_grams == 0
    assert reading.stabilized is False


def test_invalid_length_raises() -> None:
    with pytest.raises(ValueError):
        decode(b"\x00\x22")
