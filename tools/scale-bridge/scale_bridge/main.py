"""Typer CLI for the Heartbeat scale-bridge sidecar."""

from __future__ import annotations

import asyncio
import signal
from contextlib import suppress
from dataclasses import dataclass
from typing import Optional

import httpx
import typer
from bleak import BleakClient, BleakScanner
from bleak.backends.device import BLEDevice
from rich.console import Console
from rich.panel import Panel

from .api import HeartbeatApi
from .measurement import PublicationGuard, ScaleMeasurement, StandardMeasurementCollector
from .profiles import ScaleProfile, scan_service_uuids, select_profile
from .settings import BridgeSettings
from .standard import USER_CONTROL_POINT_CHARACTERISTIC_UUID, build_user_consent_payload


console = Console()
app = typer.Typer(
    add_completion=False,
    help="Heartbeat Bluetooth body-composition scale sidecar.",
    no_args_is_help=True,
)


@dataclass(frozen=True)
class ResolvedScale:
    device: BLEDevice
    profile: ScaleProfile | None


@app.callback()
def main() -> None:
    """Bridge supported Bluetooth scales to Heartbeat."""


@app.command()
def run(
    api_url: Optional[str] = typer.Option(None, help="Override SCALE_BRIDGE_API_URL."),
    token: Optional[str] = typer.Option(None, help="Override SCALE_BRIDGE_TOKEN."),
    device_address: Optional[str] = typer.Option(None, help="Skip scan and target this address/UUID."),
    scan_timeout: Optional[float] = typer.Option(None, help="Scan timeout in seconds."),
    protocol: Optional[str] = typer.Option(
        None,
        help="Protocol: auto, mi-bcs2, or bluetooth-standard.",
    ),
    notify_window_seconds: Optional[int] = typer.Option(
        None,
        help="Stop after N seconds (0 = forever).",
    ),
) -> None:
    """Connect to the scale and forward readings to the API."""

    overrides = {
        key: value
        for key, value in {
            "api_url": api_url,
            "token": token,
            "device_address": device_address,
            "scan_timeout": scan_timeout,
            "protocol": protocol,
            "notify_window_seconds": notify_window_seconds,
        }.items()
        if value is not None
    }
    settings = BridgeSettings(**overrides)

    if not settings.token:
        console.print("[bold red]SCALE_BRIDGE_TOKEN is required.[/bold red] Issue one with `php artisan scale:issue-token`.")
        raise typer.Exit(code=1)

    asyncio.run(_loop(settings))


async def _loop(settings: BridgeSettings) -> None:
    console.print(Panel.fit(
        f"API: [bold]{settings.api_url}[/bold]\n"
        f"Protocol: [bold]{settings.protocol}[/bold]\n"
        f"Scan services: {', '.join(scan_service_uuids(settings))}\n"
        f"Mi name prefixes: {', '.join(settings.name_prefixes)}",
        title="Heartbeat scale-bridge",
        border_style="rose1",
    ))

    api = HeartbeatApi(settings.api_url, settings.token)
    stop_event = asyncio.Event()

    def _request_stop(*_: object) -> None:
        stop_event.set()

    loop = asyncio.get_running_loop()
    for sig in (signal.SIGINT, signal.SIGTERM):
        with suppress(NotImplementedError):
            loop.add_signal_handler(sig, _request_stop)

    try:
        while not stop_event.is_set():
            try:
                resolved = await _resolve_device(settings)

                if resolved is None:
                    console.print("[yellow]No supported scale found; rescanning in 5s.[/yellow]")
                    await _sleep_or_stop(5.0, stop_event)
                    continue

                console.print(f"[green]Connecting to {resolved.device.name or resolved.device.address}[/green]")
                await _stream_from(resolved, settings, api, stop_event)
            except Exception as exc:  # noqa: BLE001 - we want the loop to keep going
                console.print(f"[red]Error: {exc}[/red]")
                await _sleep_or_stop(3.0, stop_event)
    finally:
        await api.aclose()
        console.print("[dim]scale-bridge stopped[/dim]")


async def _resolve_device(settings: BridgeSettings) -> ResolvedScale | None:
    if settings.device_address:
        device = await BleakScanner.find_device_by_address(
            settings.device_address,
            timeout=settings.scan_timeout,
        )
        if device is None:
            return None

        return ResolvedScale(
            device=device,
            profile=select_profile(settings, device.name, ()),
        )

    discovered = await BleakScanner.discover(
        timeout=settings.scan_timeout,
        service_uuids=scan_service_uuids(settings),
        return_adv=True,
    )

    for device, advertisement in discovered.values():
        profile = select_profile(settings, device.name, advertisement.service_uuids)
        if profile is not None:
            return ResolvedScale(device=device, profile=profile)

    return None


async def _stream_from(
    resolved: ResolvedScale,
    settings: BridgeSettings,
    api: HeartbeatApi,
    stop_event: asyncio.Event,
) -> None:
    device = resolved.device
    async with BleakClient(device) as client:
        service_uuids = tuple(service.uuid.lower() for service in client.services)
        profile = resolved.profile or select_profile(settings, device.name, service_uuids)
        if profile is None:
            raise RuntimeError(
                "The device does not expose a supported scale profile. "
                "Use --protocol to force a decoder if its advertisement is incomplete."
            )

        console.print(f"[cyan]Using {profile.display_name}[/cyan]")
        collector = StandardMeasurementCollector() if profile.combines_packets else None
        publication_guard = PublicationGuard()
        subscribed_characteristics: list[str] = []

        async def process_notification(decoder, data: bytearray) -> None:
            try:
                reading: ScaleMeasurement = decoder(bytes(data))
            except Exception as exc:  # noqa: BLE001
                console.print(f"[yellow]Skipping unparseable payload: {exc}[/yellow]")
                return

            if collector is not None:
                collected = collector.add(reading)
                if collected is None:
                    return
                reading = collected

            if not reading.is_publishable():
                return

            if publication_guard.is_duplicate(reading):
                return

            try:
                payload = await api.post_measurement(reading, device.address)
                publication_guard.mark_published(reading)
                console.print(
                    f"[green]✓ {(reading.weight_grams or 0) / 1000:.2f} kg"
                    + (f" / {reading.impedance_ohm}Ω" if reading.impedance_ohm else "")
                    + f"[/green] (id={payload.get('data', {}).get('id')})"
                )
            except httpx.HTTPError as exc:
                console.print(f"[red]API error: {exc}[/red]")

        for route in profile.notification_routes:
            characteristic = client.services.get_characteristic(route.characteristic_uuid)
            if characteristic is None:
                continue

            async def on_notify(_, data: bytearray, decoder=route.decoder) -> None:
                await process_notification(decoder, data)

            await client.start_notify(characteristic, on_notify)
            subscribed_characteristics.append(route.characteristic_uuid)

        if not subscribed_characteristics:
            raise RuntimeError(f"{profile.display_name} measurement characteristics were not found.")

        await _send_standard_consent(client, settings, profile, subscribed_characteristics)

        if settings.notify_window_seconds > 0:
            try:
                await asyncio.wait_for(stop_event.wait(), timeout=settings.notify_window_seconds)
            except asyncio.TimeoutError:
                pass
        else:
            await stop_event.wait()

        for characteristic_uuid in subscribed_characteristics:
            with suppress(Exception):
                await client.stop_notify(characteristic_uuid)


async def _send_standard_consent(
    client: BleakClient,
    settings: BridgeSettings,
    profile: ScaleProfile,
    subscribed_characteristics: list[str],
) -> None:
    if profile.identifier != "bluetooth-standard":
        return

    if settings.standard_user_id is None or settings.standard_consent_code is None:
        console.print("[dim]Standard profile is running read-only (no UDS consent configured).[/dim]")
        return

    characteristic = client.services.get_characteristic(USER_CONTROL_POINT_CHARACTERISTIC_UUID)
    if characteristic is None:
        console.print("[yellow]Scale has no User Control Point; continuing without consent.[/yellow]")
        return

    async def on_consent_response(_, data: bytearray) -> None:
        if len(data) >= 3 and data[0] == 0x20 and data[1] == 0x02 and data[2] == 0x01:
            console.print("[green]Standard scale user consent accepted.[/green]")
        else:
            console.print(f"[yellow]Standard scale consent response: {bytes(data).hex()}[/yellow]")

    if "indicate" in characteristic.properties or "notify" in characteristic.properties:
        await client.start_notify(characteristic, on_consent_response)
        subscribed_characteristics.append(USER_CONTROL_POINT_CHARACTERISTIC_UUID)

    response = "write" in characteristic.properties
    await client.write_gatt_char(
        characteristic,
        build_user_consent_payload(settings.standard_user_id, settings.standard_consent_code),
        response=response,
    )


async def _sleep_or_stop(seconds: float, stop_event: asyncio.Event) -> None:
    with suppress(asyncio.TimeoutError):
        await asyncio.wait_for(stop_event.wait(), timeout=seconds)


if __name__ == "__main__":
    app()
