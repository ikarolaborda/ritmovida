"""HTTP client for the Heartbeat Laravel API."""

from __future__ import annotations

from typing import Any

import httpx

from . import __version__
from .measurement import ScaleMeasurement


class HeartbeatApi:
    def __init__(self, base_url: str, token: str, timeout: float = 10.0) -> None:
        self._client = httpx.AsyncClient(
            base_url=base_url.rstrip("/"),
            timeout=timeout,
            headers={
                "Accept": "application/json",
                "Authorization": f"Bearer {token}",
                "User-Agent": f"heartbeat-scale-bridge/{__version__}",
            },
        )

    async def post_scale_reading(self, raw_hex: str, device_address: str | None) -> dict[str, Any]:
        return await self._post_scale_reading(
            {
                "raw_hex": raw_hex,
                "device_address": device_address,
                "source": "sidecar",
            }
        )

    async def post_measurement(
        self,
        measurement: ScaleMeasurement,
        device_address: str | None,
    ) -> dict[str, Any]:
        payload = measurement.api_payload()
        payload.update(
            {
                "device_address": device_address,
                "source": "sidecar",
            }
        )

        return await self._post_scale_reading(payload)

    async def _post_scale_reading(self, payload: dict[str, Any]) -> dict[str, Any]:
        response = await self._client.post(
            "/api/v1/scale-readings",
            json=payload,
        )
        response.raise_for_status()
        return response.json()

    async def aclose(self) -> None:
        await self._client.aclose()
