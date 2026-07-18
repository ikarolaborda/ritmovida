"""CLI entry-point tests."""

from __future__ import annotations

from typer.testing import CliRunner

from scale_bridge.main import app


runner = CliRunner()


def test_run_requires_api_token() -> None:
    result = runner.invoke(app, ["run"], env={"SCALE_BRIDGE_TOKEN": ""})

    assert result.exit_code == 1
    assert "SCALE_BRIDGE_TOKEN is required" in result.output


def test_help_lists_run_command() -> None:
    result = runner.invoke(app, ["--help"])

    assert result.exit_code == 0
    assert "run" in result.output
