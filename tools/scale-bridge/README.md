# Heartbeat scale-bridge

A small Python sidecar that bridges the **Xiaomi Mi Body Composition Scale 2** (`MIBCS` / `MIBFS`) to the Heartbeat Laravel API over BLE, using [bleak](https://github.com/hbldh/bleak).

Use this when the Web Bluetooth flow is unavailable — typically on Safari, iOS, or a server you never sit in front of.

## Install

```bash
cd tools/scale-bridge
python3 -m venv .venv
source .venv/bin/activate
pip install --upgrade pip
pip install -e .
```

## Issue a token (from the Laravel app)

```bash
php artisan scale:issue-token you@example.com
# → prints a single-use bearer token; save it as SCALE_BRIDGE_TOKEN.
```

## Run

```bash
export SCALE_BRIDGE_API_URL="http://localhost:8080"
export SCALE_BRIDGE_TOKEN="paste-the-token-here"
scale-bridge run
```

Step on the scale; every stabilized reading is decoded locally, deduplicated, and forwarded to `POST /api/v1/scale-readings`. The Laravel server re-decodes the payload (it is the source of truth) and persists the body-composition estimates.

## macOS notes

- macOS exposes a CoreBluetooth UUID instead of a MAC address. Pass it via `--device-address` once you've identified it (or let the scanner do the work).
- The terminal application running `scale-bridge` needs the **Bluetooth** permission. macOS will prompt the first time you scan.

## Linux notes

- Ensure `bluetoothd` is running and the user has access to the BLE adapter (`bluetoothctl scan on` should work).
- Bleak uses BlueZ via DBus.

## Configuration

| Env var (or CLI flag)                | Default                                       |
| ------------------------------------ | --------------------------------------------- |
| `SCALE_BRIDGE_API_URL`               | `http://localhost:8080`                       |
| `SCALE_BRIDGE_TOKEN`                 | _(required)_                                  |
| `SCALE_BRIDGE_SERVICE_UUID`          | `0000181b-0000-1000-8000-00805f9b34fb`        |
| `SCALE_BRIDGE_WEIGHT_CHARACTERISTIC_UUID` | `00002a9c-0000-1000-8000-00805f9b34fb`    |
| `SCALE_BRIDGE_NAME_PREFIXES`         | `["MIBCS","MIBFS","MI_SCALE2","MI SCALE2"]`   |
| `SCALE_BRIDGE_SCAN_TIMEOUT`          | `8.0`                                         |
| `SCALE_BRIDGE_DEVICE_ADDRESS`        | _(empty — auto-scan)_                         |

## Test

```bash
pip install -e '.[dev]'
pytest
```
