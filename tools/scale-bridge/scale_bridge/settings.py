"""Settings for the scale-bridge sidecar."""

from __future__ import annotations

from typing import List, Optional

from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


class BridgeSettings(BaseSettings):
    """Runtime settings for the sidecar.

    Values can come from environment variables, a `.env` file in the working
    directory, or the CLI flags.
    """

    model_config = SettingsConfigDict(env_file=".env", env_prefix="SCALE_BRIDGE_", extra="ignore")

    api_url: str = Field(default="http://localhost:8080", description="Base URL of the Laravel API.")
    token: str = Field(default="", description="Sanctum bearer token issued by php artisan scale:issue-token.")
    service_uuid: str = Field(default="0000181b-0000-1000-8000-00805f9b34fb")
    weight_characteristic_uuid: str = Field(default="00002a9c-0000-1000-8000-00805f9b34fb")
    name_prefixes: List[str] = Field(default_factory=lambda: ["MIBCS", "MIBFS", "MI_SCALE2", "MI SCALE2"])
    scan_timeout: float = Field(default=8.0)
    notify_window_seconds: int = Field(default=0, description="Stop after N seconds (0 = run forever).")
    device_address: Optional[str] = Field(default=None, description="Skip scan and connect directly to this address (MAC or CoreBluetooth UUID).")
