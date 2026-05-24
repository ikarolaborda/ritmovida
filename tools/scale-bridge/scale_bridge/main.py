"""Typer CLI for the Heartbeat scale-bridge sidecar."""

from __future__ import annotations

import asyncio
import signal
from contextlib import suppress
from typing import Optional

import httpx
import typer
from bleak import BleakClient, BleakScanner
from bleak.backends.device import BLEDevice
from rich.console import Console
from rich.panel import Panel

from .api import HeartbeatApi
from .decoder import decode
from .settings import BridgeSettings


console = Console()
app = typer.Typer(add_completion=False, help="Heartbeat scale-bridge sidecar (Mi Body Composition Scale 2).")


@app.command()
def run(
    api_url: Optional[str] = typer.Option(None, help="Override SCALE_BRIDGE_API_URL."),
    token: Optional[str] = typer.Option(None, help="Override SCALE_BRIDGE_TOKEN."),
    device_address: Optional[str] = typer.Option(None, help="Skip scan and target this address/UUID."),
    scan_timeout: Optional[float] = typer.Option(None, help="Scan timeout in seconds."),
    notify_window_seconds: int = typer.Option(0, help="Stop after N seconds (0 = forever)."),
) -> None:
    """Connect to the scale and forward readings to the API."""

    settings = BridgeSettings()

    if api_url:
        settings.api_url = api_url
    if token:
        settings.token = token
    if device_address:
        settings.device_address = device_address
    if scan_timeout:
        settings.scan_timeout = scan_timeout
    settings.notify_window_seconds = notify_window_seconds

    if not settings.token:
        console.print("[bold red]SCALE_BRIDGE_TOKEN is required.[/bold red] Issue one with `php artisan scale:issue-token`.")
        raise typer.Exit(code=1)

    asyncio.run(_loop(settings))


async def _loop(settings: BridgeSettings) -> None:
    console.print(Panel.fit(
        f"API: [bold]{settings.api_url}[/bold]\n"
        f"Service: {settings.service_uuid}\n"
        f"Char:    {settings.weight_characteristic_uuid}\n"
        f"Name prefixes: {', '.join(settings.name_prefixes)}",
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
                device = await _resolve_device(settings)

                if device is None:
                    console.print("[yellow]No Mi BCS2 device found; rescanning in 5s.[/yellow]")
                    await _sleep_or_stop(5.0, stop_event)
                    continue

                console.print(f"[green]Connecting to {device.name or device.address}[/green]")
                await _stream_from(device, settings, api, stop_event)
            except Exception as exc:  # noqa: BLE001 - we want the loop to keep going
                console.print(f"[red]Error: {exc}[/red]")
                await _sleep_or_stop(3.0, stop_event)
    finally:
        await api.aclose()
        console.print("[dim]scale-bridge stopped[/dim]")


async def _resolve_device(settings: BridgeSettings) -> BLEDevice | None:
    if settings.device_address:
        return await BleakScanner.find_device_by_address(settings.device_address, timeout=settings.scan_timeout)

    devices = await BleakScanner.discover(
        timeout=settings.scan_timeout,
        service_uuids=[settings.service_uuid],
    )

    for d in devices:
        name = (d.name or "").upper()
        if any(name.startswith(prefix.upper()) for prefix in settings.name_prefixes):
            return d

    return devices[0] if devices else None


async def _stream_from(
    device: BLEDevice,
    settings: BridgeSettings,
    api: HeartbeatApi,
    stop_event: asyncio.Event,
) -> None:
    async with BleakClient(device) as client:
        already_published: set[str] = set()

        async def on_notify(_, data: bytearray) -> None:
            try:
                reading = decode(bytes(data))
            except Exception as exc:  # noqa: BLE001
                console.print(f"[yellow]Skipping unparseable payload: {exc}[/yellow]")
                return

            if not reading.is_publishable():
                return

            if reading.raw_hex in already_published:
                return

            try:
                payload = await api.post_scale_reading(reading.raw_hex, device.address)
                already_published.add(reading.raw_hex)
                console.print(
                    f"[green]✓ {reading.weight_grams / 1000:.2f} kg"
                    + (f" / {reading.impedance_ohm}Ω" if reading.impedance_ohm else "")
                    + f"[/green] (id={payload.get('data', {}).get('id')})"
                )
            except httpx.HTTPError as exc:
                console.print(f"[red]API error: {exc}[/red]")

        await client.start_notify(settings.weight_characteristic_uuid, on_notify)

        if settings.notify_window_seconds > 0:
            try:
                await asyncio.wait_for(stop_event.wait(), timeout=settings.notify_window_seconds)
            except asyncio.TimeoutError:
                pass
        else:
            await stop_event.wait()

        with suppress(Exception):
            await client.stop_notify(settings.weight_characteristic_uuid)


async def _sleep_or_stop(seconds: float, stop_event: asyncio.Event) -> None:
    with suppress(asyncio.TimeoutError):
        await asyncio.wait_for(stop_event.wait(), timeout=seconds)


if __name__ == "__main__":
    app()
