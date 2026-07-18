"""Settings for the scale-bridge sidecar."""

from __future__ import annotations

from typing import Literal, Self

from pydantic import Field, model_validator
from pydantic_settings import BaseSettings, SettingsConfigDict


class BridgeSettings(BaseSettings):
    """Runtime settings for the sidecar.

    Values can come from environment variables, a `.env` file in the working
    directory, or the CLI flags.
    """

    model_config = SettingsConfigDict(env_file=".env", env_prefix="SCALE_BRIDGE_", extra="ignore")

    api_url: str = Field(default="http://localhost:8080", description="Base URL of the Laravel API.")
    token: str = Field(default="", description="Sanctum bearer token issued by php artisan scale:issue-token.")
    protocol: Literal["auto", "mi-bcs2", "bluetooth-standard"] = Field(
        default="auto",
        description="Scale protocol to auto-detect or force.",
    )
    service_uuid: str = Field(default="0000181b-0000-1000-8000-00805f9b34fb")
    weight_characteristic_uuid: str = Field(default="00002a9c-0000-1000-8000-00805f9b34fb")
    name_prefixes: list[str] = Field(default_factory=lambda: ["MIBCS", "MIBFS", "MI_SCALE2", "MI SCALE2"])
    scan_timeout: float = Field(default=8.0)
    notify_window_seconds: int = Field(default=0, description="Stop after N seconds (0 = run forever).")
    device_address: str | None = Field(default=None, description="Skip scan and connect directly to this address (MAC or CoreBluetooth UUID).")
    standard_user_id: int | None = Field(default=None, ge=0, le=255)
    standard_consent_code: int | None = Field(default=None, ge=0, le=9999)

    @model_validator(mode="after")
    def validate_standard_consent(self) -> Self:
        if (self.standard_user_id is None) != (self.standard_consent_code is None):
            raise ValueError(
                "SCALE_BRIDGE_STANDARD_USER_ID and SCALE_BRIDGE_STANDARD_CONSENT_CODE "
                "must be configured together."
            )

        return self
