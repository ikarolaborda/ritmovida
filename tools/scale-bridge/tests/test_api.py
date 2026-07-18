"""HTTP client smoke tests using respx."""

from __future__ import annotations

from datetime import datetime, timezone

import httpx
import pytest
import respx

from scale_bridge.api import HeartbeatApi
from scale_bridge.decoder import decode
from scale_bridge.measurement import ScaleMeasurement


@respx.mock
@pytest.mark.asyncio
async def test_post_scale_reading_sends_bearer_token_and_payload() -> None:
    route = respx.post("https://heartbeat.test/api/v1/scale-readings").mock(
        return_value=httpx.Response(201, json={"data": {"id": 42}}),
    )

    api = HeartbeatApi(base_url="https://heartbeat.test", token="tok_abc")
    try:
        result = await api.post_scale_reading(raw_hex="00ff", device_address="AA:BB")
    finally:
        await api.aclose()

    assert result == {"data": {"id": 42}}
    assert route.called
    request = route.calls.last.request
    assert request.headers["Authorization"] == "Bearer tok_abc"
    assert request.headers["User-Agent"] == "heartbeat-scale-bridge/0.2.0"
    body = request.content.decode()
    assert '"raw_hex":"00ff"' in body
    assert '"device_address":"AA:BB"' in body
    assert '"source":"sidecar"' in body


@respx.mock
@pytest.mark.asyncio
async def test_post_scale_reading_raises_on_http_error() -> None:
    respx.post("https://heartbeat.test/api/v1/scale-readings").mock(
        return_value=httpx.Response(422, json={"message": "bad"}),
    )

    api = HeartbeatApi(base_url="https://heartbeat.test", token="tok_abc")
    try:
        with pytest.raises(httpx.HTTPStatusError):
            await api.post_scale_reading(raw_hex="00", device_address=None)
    finally:
        await api.aclose()


@respx.mock
@pytest.mark.asyncio
async def test_post_normalized_standard_measurement() -> None:
    route = respx.post("https://heartbeat.test/api/v1/scale-readings").mock(
        return_value=httpx.Response(201, json={"data": {"id": 43}}),
    )
    measurement = ScaleMeasurement(
        weight_grams=75_000,
        impedance_ohm=500,
        stabilized=True,
        has_impedance=True,
        unit_is_lbs=False,
        raw_hex="0006b9008813983a",
        protocol="bluetooth-standard",
        measured_at=datetime(2026, 7, 18, 11, 20, 30, tzinfo=timezone.utc),
    )

    api = HeartbeatApi(base_url="https://heartbeat.test", token="tok_abc")
    try:
        result = await api.post_measurement(measurement, device_address="AA:BB")
    finally:
        await api.aclose()

    assert result == {"data": {"id": 43}}
    body = route.calls.last.request.content.decode()
    assert '"weight_g":75000' in body
    assert '"impedance_ohm":500' in body
    assert '"stabilized":true' in body
    assert '"measured_at":"2026-07-18T11:20:30+00:00"' in body
    assert '"raw_hex"' not in body


@respx.mock
@pytest.mark.asyncio
async def test_post_xiaomi_measurement_keeps_server_side_raw_decoding() -> None:
    route = respx.post("https://heartbeat.test/api/v1/scale-readings").mock(
        return_value=httpx.Response(201, json={"data": {"id": 44}}),
    )
    measurement = decode(
        bytes((0x00, 0x22, 0xEA, 0x07, 0x05, 0x18, 0x0A, 0x1E, 0x00, 0xF4, 0x01, 0x98, 0x3A))
    )

    api = HeartbeatApi(base_url="https://heartbeat.test", token="tok_abc")
    try:
        await api.post_measurement(measurement, device_address="AA:BB")
    finally:
        await api.aclose()

    body = route.calls.last.request.content.decode()
    assert f'"raw_hex":"{measurement.raw_hex}"' in body
    assert '"weight_g"' not in body
