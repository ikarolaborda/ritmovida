"""HTTP client smoke tests using respx."""

from __future__ import annotations

import httpx
import pytest
import respx

from scale_bridge.api import HeartbeatApi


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
