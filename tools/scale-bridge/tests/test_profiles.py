"""Profile selection tests."""

from __future__ import annotations

import pytest
from pydantic import ValidationError

from scale_bridge.profiles import scan_service_uuids, select_profile
from scale_bridge.settings import BridgeSettings
from scale_bridge.standard import BODY_COMPOSITION_SERVICE_UUID, WEIGHT_SCALE_SERVICE_UUID


def _settings(**overrides: object) -> BridgeSettings:
    return BridgeSettings(_env_file=None, **overrides)


def test_auto_detection_prefers_xiaomi_custom_payload_by_name() -> None:
    profile = select_profile(
        _settings(),
        device_name="MIBFS",
        service_uuids=(BODY_COMPOSITION_SERVICE_UUID,),
    )

    assert profile is not None
    assert profile.identifier == "mi-bcs2"


def test_auto_detection_selects_bluetooth_standard_services() -> None:
    profile = select_profile(
        _settings(),
        device_name="BF105",
        service_uuids=(WEIGHT_SCALE_SERVICE_UUID,),
    )

    assert profile is not None
    assert profile.identifier == "bluetooth-standard"


def test_forced_profile_does_not_require_advertised_services() -> None:
    profile = select_profile(
        _settings(protocol="bluetooth-standard"),
        device_name=None,
        service_uuids=(),
    )

    assert profile is not None
    assert profile.identifier == "bluetooth-standard"


def test_unknown_auto_detected_device_is_ignored() -> None:
    assert select_profile(_settings(), device_name="Unknown", service_uuids=()) is None


def test_scan_services_cover_xiaomi_and_bluetooth_sig_profiles() -> None:
    services = scan_service_uuids(_settings())

    assert BODY_COMPOSITION_SERVICE_UUID in services
    assert WEIGHT_SCALE_SERVICE_UUID in services
    assert len(services) == len(set(services))


def test_standard_user_and_consent_must_be_configured_together() -> None:
    with pytest.raises(ValidationError, match="must be configured together"):
        _settings(standard_user_id=3)
