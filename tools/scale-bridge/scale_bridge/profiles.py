"""Scale profile discovery and notification routing."""

from __future__ import annotations

from collections.abc import Callable, Iterable
from dataclasses import dataclass

from .decoder import decode as decode_mi_bcs2
from .measurement import ScaleMeasurement
from .settings import BridgeSettings
from .standard import (
    BODY_COMPOSITION_MEASUREMENT_CHARACTERISTIC_UUID,
    BODY_COMPOSITION_SERVICE_UUID,
    USER_DATA_SERVICE_UUID,
    WEIGHT_MEASUREMENT_CHARACTERISTIC_UUID,
    WEIGHT_SCALE_SERVICE_UUID,
    decode_standard_body_composition,
    decode_standard_weight,
)


Decoder = Callable[[bytes], ScaleMeasurement]


@dataclass(frozen=True)
class NotificationRoute:
    characteristic_uuid: str
    decoder: Decoder


@dataclass(frozen=True)
class ScaleProfile:
    identifier: str
    display_name: str
    service_uuids: tuple[str, ...]
    notification_routes: tuple[NotificationRoute, ...]
    combines_packets: bool = False


def available_profiles(settings: BridgeSettings) -> tuple[ScaleProfile, ...]:
    return (_mi_bcs2_profile(settings), _standard_profile())


def scan_service_uuids(settings: BridgeSettings) -> list[str]:
    profiles = _requested_profiles(settings)
    return list(dict.fromkeys(uuid for profile in profiles for uuid in profile.service_uuids))


def select_profile(
    settings: BridgeSettings,
    device_name: str | None,
    service_uuids: Iterable[str],
) -> ScaleProfile | None:
    profiles = available_profiles(settings)

    if settings.protocol != "auto":
        return next(profile for profile in profiles if profile.identifier == settings.protocol)

    normalized_name = (device_name or "").upper()
    if any(normalized_name.startswith(prefix.upper()) for prefix in settings.name_prefixes):
        return profiles[0]

    normalized_services = {uuid.lower() for uuid in service_uuids}
    standard = profiles[1]
    if normalized_services.intersection(standard.service_uuids):
        return standard

    return None


def _requested_profiles(settings: BridgeSettings) -> tuple[ScaleProfile, ...]:
    profiles = available_profiles(settings)
    if settings.protocol == "auto":
        return profiles

    return tuple(profile for profile in profiles if profile.identifier == settings.protocol)


def _mi_bcs2_profile(settings: BridgeSettings) -> ScaleProfile:
    return ScaleProfile(
        identifier="mi-bcs2",
        display_name="Xiaomi Mi Body Composition Scale 2",
        service_uuids=(settings.service_uuid.lower(),),
        notification_routes=(
            NotificationRoute(settings.weight_characteristic_uuid.lower(), decode_mi_bcs2),
        ),
    )


def _standard_profile() -> ScaleProfile:
    return ScaleProfile(
        identifier="bluetooth-standard",
        display_name="Bluetooth SIG Weight / Body Composition",
        service_uuids=(
            WEIGHT_SCALE_SERVICE_UUID,
            BODY_COMPOSITION_SERVICE_UUID,
            USER_DATA_SERVICE_UUID,
        ),
        notification_routes=(
            NotificationRoute(WEIGHT_MEASUREMENT_CHARACTERISTIC_UUID, decode_standard_weight),
            NotificationRoute(
                BODY_COMPOSITION_MEASUREMENT_CHARACTERISTIC_UUID,
                decode_standard_body_composition,
            ),
        ),
        combines_packets=True,
    )
