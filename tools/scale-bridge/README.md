# Heartbeat scale-bridge

A small Python sidecar that bridges Bluetooth weight and body-composition scales to the Heartbeat Laravel API over BLE, using [bleak](https://github.com/hbldh/bleak).

## Supported protocols

| Protocol | BLE services / characteristics | Notes |
| --- | --- | --- |
| Xiaomi Mi Body Composition Scale 2 | `0x181B` / Mi-custom `0x2A9C` | Existing `MIBCS` / `MIBFS` support; raw 13-byte frames remain server-decoded. |
| Bluetooth SIG Weight Scale | `0x181D` / `0x2A9D` | Weight, timestamp, and user ID; SI and imperial units. |
| Bluetooth SIG Body Composition | `0x181B` / standard `0x2A9C` | Weight, impedance, body-fat packet parsing, and multi-characteristic packet merging. |

Auto-detection distinguishes Xiaomi's custom payload by its configured name prefixes and otherwise uses advertised standard services. Proprietary Renpho, Yunmai, Xiaomi S400/S800, and similar protocols still need dedicated adapters; sharing a Bluetooth radio does not make their payloads compatible with the SIG profiles.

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

Step on the scale; every completed reading is decoded, deduplicated, and forwarded to `POST /api/v1/scale-readings`. The Laravel server remains the source of truth for Heartbeat's body-composition estimates. Xiaomi raw frames are re-decoded by Laravel; standard-profile measurements are normalized by the sidecar because their packet layout differs. Scale-reported body-fat fields are parsed so optional fields stay aligned, while Heartbeat deliberately recomputes its stored estimates from weight, impedance, and the user's profile.

To force a profile when a device does not advertise enough information:

```bash
scale-bridge run --protocol bluetooth-standard --device-address "AA:BB:CC:DD:EE:FF"
```

Some standard-profile scales protect measurements with the Bluetooth User Data Service. If the user is already registered on the scale, configure both values before starting the bridge:

```bash
export SCALE_BRIDGE_STANDARD_USER_ID=1
export SCALE_BRIDGE_STANDARD_CONSENT_CODE=1234
```

The bridge sends the standard consent command on connection. Registering a brand-new user and synchronizing profile attributes still requires the manufacturer's app.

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
| `SCALE_BRIDGE_PROTOCOL`              | `auto` (`mi-bcs2`, `bluetooth-standard`)      |
| `SCALE_BRIDGE_SERVICE_UUID`          | `0000181b-0000-1000-8000-00805f9b34fb`        |
| `SCALE_BRIDGE_WEIGHT_CHARACTERISTIC_UUID` | `00002a9c-0000-1000-8000-00805f9b34fb`    |
| `SCALE_BRIDGE_NAME_PREFIXES`         | `["MIBCS","MIBFS","MI_SCALE2","MI SCALE2"]`   |
| `SCALE_BRIDGE_SCAN_TIMEOUT`          | `8.0`                                         |
| `SCALE_BRIDGE_DEVICE_ADDRESS`        | _(empty — auto-scan)_                         |
| `SCALE_BRIDGE_STANDARD_USER_ID`      | _(empty — read-only standard profile)_        |
| `SCALE_BRIDGE_STANDARD_CONSENT_CODE` | _(empty — read-only standard profile)_        |

## Test

```bash
pip install -e '.[dev]'
pytest
```
