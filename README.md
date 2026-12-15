<p align="center">
  <img src="docs/brand/logo-readme.svg" alt="ritmovida — weigh, understand, improve" width="640">
</p>

<p align="center">
  <em>Personal health &amp; body-composition tracker that ingests Xiaomi Mi Body Composition Scale 2 readings over Bluetooth, decodes them server-side, derives metrics, and surfaces trends plus AI coaching.</em>
</p>

---

![PHP](https://img.shields.io/badge/PHP-8.6-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire-4%20%2F%20Volt-FB70A9)
![Python](https://img.shields.io/badge/Python-3.11%2B-3776AB?logo=python&logoColor=white)
![License](https://img.shields.io/badge/license-GPL--3.0-blue)

A personal fullstack health & fitness tracker built on Laravel 13 (PHP 8.6),
Livewire 4 / Volt, Tailwind v4 + Flux, Postgres 19, Redis 8.12, and an embedded
AI coach powered by [Prism PHP](https://prismphp.com) with Tavily web search.

It ingests body-composition readings from a **Xiaomi Mi Body Composition Scale 2**
over Bluetooth — either via **Web Bluetooth** in the browser or a **Python
`bleak` sidecar** — decodes them server-side, derives metrics, and surfaces
trends plus AI-generated coaching.

Features:

- Mi Body Composition Scale 2 ingestion via **Web Bluetooth** (Chrome/Edge
  desktop + Android Chrome) and a **Python `bleak` sidecar** for everything
  else (Safari/iOS, headless Linux, Raspberry Pi).
- Manual logging of meals, workouts, water, sleep, steps, mood.
- Body-composition estimates (BMI, body-fat %, water %, muscle mass, BMR,
  visceral fat, metabolic age) computed server-side from each scale reading.
- Goals (weight, body fat, steps, kcal, sleep, water, workout frequency)
  with active / paused / completed status.
- Built-in **Health Coach** chat with tools to search your own logs and the
  live web, plus a scheduled **weekly coaching report** persisted as
  Markdown.

> Heartbeat is for personal trend tracking. It is **not** a medical device.

---

## AI-assisted development with Codex and GPT-5.6 Sol

Parts of Heartbeat were implemented with [OpenAI Codex](https://developers.openai.com/codex/)
using [`gpt-5.6-sol`](https://learn.chatgpt.com/docs/models#recommended-models)
as a development-time reasoning model. Sol was used for
complex, multi-step work such as tracing data flows across Laravel and the
Python sidecar, comparing implementation options, researching primary sources,
and checking edge cases. Codex supplied the repository-aware workflow around
that reasoning: inspecting the codebase, editing files, running commands and
tests, reviewing diffs, and organizing changes into focused commits.

The existing architecture remained the design authority throughout this work:

- The repository's [`AGENTS.md`](AGENTS.md) instructions and nearby
  implementation patterns defined the Laravel, Livewire/Volt, Prism, PHPUnit,
  and formatting conventions to follow. New behavior reused the existing
  actions, enums, form requests, API resources, Eloquent relationships,
  factories, and agent-tool boundaries.
- Codex inspected sibling files before creating or modifying components. For
  example, scale support continued through the shared measurement decoder and
  ingestion pipeline, while diabetes support extended the existing profile,
  measurements, API, and Health Coach layers instead of introducing a parallel
  subsystem.
- The PHP application remains authoritative for validation, persistence, and
  derived health data. Python sidecar changes stay at the BLE discovery,
  decoding-adapter, and API-client boundary established by the project.
- Laravel Boost, package documentation, MCP tools, and primary scientific
  sources were used where version-specific or health-related accuracy mattered.
  Retrieved evidence was converted into bounded, cited agent context rather
  than copied directly into application logic.
- Every implementation change was paired with focused PHPUnit or pytest
  coverage where applicable, followed by formatting, relevant regression
  tests, diff review, and—before major merges—the complete test suite.

This workflow was used for features including multi-profile scale ingestion,
HealthKit-derived vitals, twice-daily diabetes glucose tracking, and the
diabetes-aware evidence retrieval tools. All generated changes were reviewed
against the repository's conventions and verified by executable tests before
being accepted.

`gpt-5.6-sol` is **not** a runtime dependency of Heartbeat. The embedded Health
Coach continues to use the provider and model configured through Prism and the
application environment; changing the development model does not change the
model used for end-user coaching.

---

## Architecture

```
                        ┌────────────────────────┐
   Mi BCS2 scale ──BLE──▶ Web Bluetooth (Chrome) │
        │               └───────────┬────────────┘
        │ BLE                       │ raw 13-byte hex
        ▼                           ▼
  ┌──────────────┐           ┌─────────────────────────────┐
  │ Python bleak │──POST────▶│ POST /api/v1/scale-readings │ (Sanctum)
  │   sidecar    │  Sanctum  └──────────────┬──────────────┘
  └──────────────┘                          │
                                            ▼
                            App\Actions\Scale\IngestScaleReading
                                            │
                     ┌──────────────────────┼───────────────────────┐
                     ▼                      ▼                       ▼
            MiBcs2Decoder         BodyCompositionCalculator    ScaleReading +
        (authoritative decode)   (BMI, fat%, water, BMR, …)    BodyComposition
                                                                     │
                                                                     ▼
                                            Livewire/Volt + Flux UI (dashboard,
                                            measurements) ◀── HealthCoach (Prism)
```

Both Bluetooth paths upload the **same raw payload** to the **same endpoint**
and run the **same authoritative PHP decoder** (`App\Services\Bluetooth\MiBcs2Decoder`),
so the server is always the single source of truth. Ingestion is idempotent on
`(user_id, measured_at, weight_g)`, so the scale's follow-up impedance frame
updates the same reading rather than duplicating it.

| Layer        | Tech                                                        |
| ------------ | ----------------------------------------------------------- |
| Web / UI     | Livewire 4 + Volt SFCs, Flux UI, Tailwind v4, Alpine        |
| HTTP API     | Sanctum-authenticated `/api/v1` for the sidecar             |
| Domain       | Eloquent models, enums, policies, factories                 |
| Bluetooth    | PHP decoder + Python `bleak` sidecar (shared 13-byte format)|
| AI           | Prism PHP agent (`gpt-4o-mini` default) + Tavily web search |
| Data         | Postgres 19 (`jsonb`, `timestamptz`), Redis 8.12               |
| Runtime      | Multi-stage Docker (app, nginx, queue, scheduler)           |

---

## Prerequisites

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (24+).
- (Optional, for the BLE sidecar) Python **3.11+** and [uv](https://docs.astral.sh/uv/).
- An [OpenAI API key](https://platform.openai.com/api-keys) and a
  [Tavily search key](https://tavily.com).

For a local install, use PHP 8.6, Composer 2.11 and Node.js 26.

---

## Quickstart (Docker)

**Upgrading an existing PostgreSQL 17 database** — Stop writes and take a
verified logical backup with `pg_dump --no-owner` while 17 is still running.
Keep the old volume intact. Set `POSTGRES_VOLUME=heartbeat_pgdata19` in
`.env` to select a new, empty volume for 19. Start only the database with
`docker compose up -d postgres`, restore the dump with `psql`, and verify
the row counts before starting the app and running pending migrations.
Skip the copy and seed steps below for an existing installation.

Start a new installation with these commands.

```bash
cp .env.example .env

make up                # boots app, nginx, postgres, redis, queue, scheduler
make composer c=install
make key
make migrate
make seed              # foods + exercises catalog
```

Visit <http://localhost:8080>, register a user, and you're in.

Useful targets (`make help` for the full list):

| Target          | Purpose                                         |
| --------------- | ----------------------------------------------- |
| `make up`       | Boot the dev stack in the background            |
| `make up-watch` | Boot + `docker compose watch` (live file sync)  |
| `make up-tools` | Boot + the `tools` profile (pgAdmin on :5050)   |
| `make down`     | Stop everything                                 |
| `make health`   | Show health status per container                |
| `make shell`    | Open a shell inside the `app` container         |
| `make artisan c="route:list"` | Run an artisan command            |
| `make test`     | Run the PHPUnit suite (`--compact`)             |
| `make pint`     | Format dirty PHP files                          |
| `make fresh`    | Drop + remigrate + reseed                       |
| `make prod-build` / `make prod-up` | Build & run the `app-prod` stage |

You can also run the conventional `composer dev` (server + queue + pail +
vite) if you have PHP 8.6 locally, or `composer dev:docker` to boot the
stack and tail logs.

### Docker layout

The `docker/Dockerfile` is multi-stage and reusable — each service in
`docker-compose.yml` selects the smallest image it needs via `target:`.
BuildKit cache mounts keep `composer install` and `npm ci` fast across
rebuilds, and the build deps are dropped from the final image.

| Stage            | Used by                              | Purpose                                                |
| ---------------- | ------------------------------------ | ------------------------------------------------------ |
| `base`           | every stage below                    | PHP 8.6 + extensions + composer + `tini` + non-root user |
| `composer-prod`  | `app-prod`, `ci`                     | `composer install --no-dev` with cache mount           |
| `composer-dev`   | `app-dev`, `ci`                      | `composer install` (dev deps)                          |
| `node-deps`      | `frontend-build`, `app-dev`          | `npm ci` with cache mount                              |
| `frontend-build` | `app-prod`                           | `npm run build` (Vite) — produces `public/build/`      |
| `app-dev`        | `make up` (default)                  | bind-mounted source for live editing                   |
| `app-prod`       | `make prod-up`                       | immutable image, assets + vendor baked in              |
| `ci`             | CI runners                           | dev deps as root, default `CMD` runs the test suite    |

Each long-running container runs with `init: true` so the queue and
scheduler workers receive a clean `SIGTERM` on `docker stop`, and every
service has a `healthcheck` so `depends_on: { condition: service_healthy }`
gates startup ordering.

For production, build the `app-prod` stage with the override file:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml build
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d
# or simply: make prod-up
```

---

## Environment

The most important keys in `.env` (see [.env.example](.env.example) for the
full set):

| Key                       | Meaning                                                                |
| ------------------------- | ---------------------------------------------------------------------- |
| `APP_URL`                 | Used by the sidecar and AI agent for absolute URLs                     |
| `DB_HOST=postgres`        | Docker service name; use `127.0.0.1` for direct PHP                    |
| `REDIS_HOST=redis`        | Same idea — `127.0.0.1` outside Docker                                 |
| `OPENAI_API_KEY`          | Required to talk to the coach. Any Prism-supported provider works.    |
| `PRISM_DEFAULT_PROVIDER`  | Defaults to `openai`. Set `HEARTBEAT_COACH_PROVIDER` to override.      |
| `HEARTBEAT_COACH_MODEL`   | Defaults to `gpt-4o-mini`.                                             |
| `TAVILY_API_KEY`          | Enables the `search_web` tool. Tool gracefully fails when missing.    |
| `SCALE_BRIDGE_TOKEN_NAME` | The Sanctum token name issued by `php artisan scale:issue-token`.    |
| `HEARTBEAT_TIMEZONE`      | Drives the weekly coaching schedule and per-user defaults.             |

The AI coach and Tavily are **optional** — without keys the coach UI will
report the failure rather than crash.

---

## Pairing the Mi Body Composition Scale 2

You have two complementary paths. Both upload through the same
`POST /api/v1/scale-readings` endpoint, and both run the same authoritative
PHP decoder (`App\Services\Bluetooth\MiBcs2Decoder`).

### Path A — Web Bluetooth (default, zero setup)

1. Open the app in **Chrome** or **Edge** on **desktop**, or **Chrome on
   Android**. Web Bluetooth is not supported in Safari/Firefox/iOS.
2. Go to **Measurements → Pair your scale**.
3. Click **Connect scale**, step onto the scale, and pick `MIBCS*` /
   `MIBFS*` from the browser's device picker.
4. Stabilized readings stream into the dashboard in real time.

In production the page **must be served over HTTPS** for `navigator.bluetooth`
to be available.

### Path B — Python sidecar (Safari/iOS users, headless boxes)

The sidecar lives in [`tools/scale-bridge/`](tools/scale-bridge). It speaks
BLE locally (via `bleak`), runs the same decoder, and POSTs each stabilized
reading to the API with a Sanctum bearer token.

```bash
# 1. Issue a token for your account (run inside the app container):
make issue-token user="you@example.com"
# → copy the token string it prints

# 2. Install the sidecar (Python 3.11+ required):
cd tools/scale-bridge
uv sync --locked

# 3. Run it (or use `make bridge-run` from the repo root):
.venv/bin/scale-bridge run \
  --api-url http://localhost:8080 \
  --token <paste-token>
```

#### macOS BLE gotchas

- The first run will prompt for the system Bluetooth permission. Approve it
  for the terminal app you launched the sidecar from (Terminal / iTerm /
  VS Code). If the prompt never appears, go to **System Settings →
  Privacy & Security → Bluetooth** and add the app manually.
- macOS exposes BLE devices by CoreBluetooth UUID, **not** MAC address. The
  sidecar handles that transparently; just don't be alarmed when the
  `--device` arg expects a UUID.
- If discovery times out, kill the Bluetooth daemon: `sudo pkill -9
  bluetoothd` (macOS will respawn it within a second or two).

#### Linux notes

- Ensure your user is in the `bluetooth` group.
- `bluetoothd` must be running (`systemctl status bluetooth`).

---

## AI Health Coach

The coach is implemented in `app/Agents/HealthCoach/`. It composes a per-user
Prism `text()` request with seven tools:

| Tool                       | Purpose                                              |
| -------------------------- | ---------------------------------------------------- |
| `search_web`               | Tavily live search                                   |
| `get_recent_measurements`  | Scale + body composition history                     |
| `get_daily_logs`           | Water / sleep / steps / mood                         |
| `get_meal_summary`         | Per-day kcal + macro aggregates                      |
| `get_workout_summary`      | Workout count, minutes, RPE, sets-per-category       |
| `get_active_goals`         | Currently-active goals                               |
| `log_recommendation`       | Persists the assistant's advice as `AiRecommendation`|

The chat (`Coach` in the sidebar) is a Volt component that streams the
assistant's tokens via Livewire's native `$this->stream()`.

A **weekly coaching report** runs every Monday 07:00 in
`HEARTBEAT_TIMEZONE` (configured in [routes/console.php](routes/console.php))
via the `App\Jobs\GenerateWeeklyCoachingReport` job. It uses Prism's
structured-output mode against an `ObjectSchema` covering
`summary / wins / risks / next_week_focus / meal_suggestions /
workout_plan / sources`, and persists the rendered Markdown as an
`AiRecommendation` of kind `weekly`.

---

## Testing

```bash
make test                            # full PHP suite (PHPUnit 13)
php artisan test --compact --filter Coach    # filter by name
vendor/bin/pint --dirty --format agent       # format dirty files
```

The browser suite uses a temporary SQLite database and a simulated checkout
SDK. Stop the Vite dev server and run these commands from the project root
with PHP dependencies installed. Set `E2E_CHANNEL=chrome` to use an installed
Chrome browser and skip the Chromium download.

```bash
npm ci
npm run build
npx playwright install chromium --only-shell
npm run test:e2e
```

The Python sidecar has a small pytest suite covering the decoder golden
vectors and the API client (`respx` mocks `httpx`):

```bash
make bridge-test                     # uv installs the locked dependencies
```

The PHP suite runs against SQLite by default (`phpunit.xml`), but every
migration is Postgres-compatible (the `jsonb`, `timestamptz`, and
extensions in `docker/postgres/init.sql` are all wired up).

---

## Project layout (highlights)

```
app/
  Agents/HealthCoach/        # Prism agent + tools
  Actions/Scale/             # IngestScaleReading (used by API + Livewire)
  Http/Controllers/Api/V1/   # Sanctum-protected sidecar API
  Jobs/                      # GenerateWeeklyCoachingReport
  Services/Bluetooth/        # MiBcs2Decoder + measurement value object
  Services/Health/           # BodyCompositionCalculator
docker/                      # Dockerfile + nginx + postgres bootstrap
resources/
  agents/health-coach.system.md
  views/livewire/            # Volt SFCs (auth, dashboard, scale, coach, …)
tools/scale-bridge/          # Python BLE sidecar (bleak)
.agent/docs-cache/context7/  # Local cache of Context7 retrievals
```

---

## Deploying

Production deployment is intentionally out of scope for v1, but the simplest
path is [Laravel Cloud](https://cloud.laravel.com) for the app + Postgres,
running the Python sidecar on the same machine as the scale (e.g. a
Raspberry Pi). Make sure the public URL is **HTTPS** so Web Bluetooth works
in browsers.

## License

GPL-3.0. The full license is in [LICENSE](LICENSE) (verbatim FSF GPL-3.0);
the project copyright notice is in [COPYRIGHT](COPYRIGHT).
