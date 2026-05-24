"""HTTP client for the Heartbeat Laravel API."""

from __future__ import annotations

from typing import Any, Dict

import httpx


class HeartbeatApi:
    def __init__(self, base_url: str, token: str, timeout: float = 10.0) -> None:
        self._client = httpx.AsyncClient(
            base_url=base_url.rstrip("/"),
            timeout=timeout,
            headers={
                "Accept": "application/json",
                "Authorization": f"Bearer {token}",
                "User-Agent": "heartbeat-scale-bridge/0.1.0",
            },
        )

    async def post_scale_reading(self, raw_hex: str, device_address: str | None) -> Dict[str, Any]:
        response = await self._client.post(
            "/api/v1/scale-readings",
            json={
                "raw_hex": raw_hex,
                "device_address": device_address,
                "source": "sidecar",
            },
        )
        response.raise_for_status()
        return response.json()

    async def aclose(self) -> None:
        await self._client.aclose()
