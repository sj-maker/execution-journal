"""Read MT5 closed positions; output allowlisted metadata and net R as JSON.

No broker credentials, trade APIs, files, network endpoints or database writes.
Only initialize/terminal_info/account_info/positions_get/history_deals_get/shutdown
are used. The calling application decides whether reviewed rows are imported.
"""
from __future__ import annotations

import argparse
from collections import defaultdict
from datetime import datetime, timezone
from decimal import Decimal, InvalidOperation, ROUND_HALF_UP
import importlib
import json
from pathlib import Path
import re
import sys
from typing import Any, Iterable
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError


BUY, SELL = 0, 1
ENTRY_IN, ENTRY_OUT, ENTRY_INOUT, ENTRY_OUT_BY = 0, 1, 2, 3
MAX_ROWS = 2000
MAX_DEALS = 100000
UTC = timezone.utc


class BridgeError(Exception):
    """Errors contain fixed codes/messages, never broker data or monetary values."""

    def __init__(self, code: str, message: str):
        super().__init__(message)
        self.code = code


def value(record: Any, key: str, default: Any = None) -> Any:
    return record.get(key, default) if isinstance(record, dict) else getattr(record, key, default)


def decimal_number(raw: Any, label: str, *, positive: bool = False) -> Decimal:
    if isinstance(raw, bool) or not isinstance(raw, (str, int, float, Decimal)):
        raise BridgeError("INVALID_HISTORY", f"Invalid {label} in terminal history.")
    try:
        number = Decimal(str(raw))
    except (InvalidOperation, ValueError):
        raise BridgeError("INVALID_HISTORY", f"Invalid {label} in terminal history.") from None
    if not number.is_finite() or (positive and number <= 0):
        raise BridgeError("INVALID_HISTORY", f"Invalid {label} in terminal history.")
    return number


def risk_value(raw: Any) -> Decimal:
    number = decimal_number(raw, "1R baseline", positive=True)
    if number > Decimal("1000000000"):
        raise BridgeError("INVALID_RISK", "The 1R baseline is outside the supported range.")
    return number


def positive_integer(raw: Any, label: str) -> int:
    if isinstance(raw, bool) or not re.fullmatch(r"[1-9][0-9]{0,19}", str(raw)):
        raise BridgeError("INVALID_HISTORY", f"Invalid {label} in terminal history.")
    return int(raw)


def deal_stamp(record: Any) -> int:
    raw = value(record, "time_msc")
    if raw is not None and int(raw) > 0:
        return positive_integer(raw, "deal timestamp")
    return positive_integer(value(record, "time"), "deal timestamp") * 1000


def local_time(milliseconds: int, zone: ZoneInfo) -> str:
    try:
        return datetime.fromtimestamp(milliseconds / 1000, UTC).astimezone(zone).strftime("%Y-%m-%d %H:%M:%S")
    except (OverflowError, ValueError, OSError):
        raise BridgeError("INVALID_HISTORY", "An unsupported timestamp was returned by the terminal.") from None


def fixed(number: Decimal, precision: int) -> str:
    result = number.quantize(Decimal(1).scaleb(-precision), rounding=ROUND_HALF_UP)
    if result == 0:
        result = abs(result)
    return f"{result:.{precision}f}"


def position_to_row(
    records: Iterable[Any],
    risk: Decimal,
    zone: ZoneInfo,
    *,
    active: bool = False,
    since_msc: int = 0,
    until_msc: int | None = None,
) -> tuple[dict[str, str] | None, str | None]:
    """Collapse a complete position lifetime; never approximate reversals/missing legs.

    Returns (row, None) or (None, fixed_warning_code). Costs are included from
    every attached deal, including entry commission. Unallocated account charges
    cannot safely be assigned to a position and are handled by the caller.
    """
    records = list(records)
    if not records:
        return None, "empty_position_history"
    if active:
        return None, "position_still_open"
    records.sort(key=lambda d: (deal_stamp(d), positive_integer(value(d, "ticket"), "deal ticket")))
    positions = {positive_integer(value(d, "position_id"), "position identifier") for d in records}
    if len(positions) != 1:
        return None, "mixed_position_identifiers"
    tickets = [positive_integer(value(d, "ticket"), "deal ticket") for d in records]
    if len(tickets) != len(set(tickets)):
        return None, "duplicate_deal_history"
    trading = [d for d in records if value(d, "type") in (BUY, SELL)]
    if not trading:
        return None, "missing_trade_deals"
    if any(value(d, "entry") == ENTRY_INOUT for d in trading):
        return None, "reversal_not_supported"
    if any(value(d, "entry") not in (ENTRY_IN, ENTRY_OUT, ENTRY_OUT_BY) for d in trading):
        return None, "unknown_entry_type"
    if value(trading[0], "entry") != ENTRY_IN:
        return None, "opening_deal_missing"
    first_type = value(trading[0], "type")
    symbols = {str(value(d, "symbol", "")).strip().upper() for d in trading}
    if len(symbols) != 1 or not re.fullmatch(r"[A-Z0-9][A-Z0-9._/ -]{0,31}", next(iter(symbols), "")):
        return None, "inconsistent_position_symbol"

    opened = exited = net_volume = Decimal(0)
    entry_value = exit_value = Decimal(0)
    opening_stamp = closing_stamp = None
    for deal in trading:
        volume = decimal_number(value(deal, "volume"), "deal volume", positive=True)
        price = decimal_number(value(deal, "price"), "deal price", positive=True)
        if price >= Decimal("10000000000"):
            return None, "price_out_of_range"
        incoming = value(deal, "entry") == ENTRY_IN
        if incoming:
            # Netting reversals and contradictory entries require a different
            # attribution model. Do not silently manufacture a journal order.
            if value(deal, "type") != first_type or (opened and net_volume == 0):
                return None, "position_lifetime_ambiguous"
            opened += volume
            net_volume += volume
            entry_value += volume * price
            opening_stamp = deal_stamp(deal) if opening_stamp is None else opening_stamp
        else:
            if value(deal, "type") == first_type:
                return None, "inconsistent_exit_direction"
            net_volume -= volume
            if net_volume < 0:
                return None, "opening_volume_missing"
            exited += volume
            exit_value += volume * price
            closing_stamp = deal_stamp(deal)
    if net_volume != 0 or opened != exited or not opening_stamp or not closing_stamp:
        return None, "position_not_fully_closed"
    if closing_stamp < opening_stamp:
        return None, "close_before_open"
    if closing_stamp < since_msc or (until_msc is not None and closing_stamp > until_msc):
        return None, "outside_selected_range"

    # Position-linked cash components never leave this function or reach JSON.
    total = sum((sum((decimal_number(value(d, field, 0), "deal cost") for field in ("profit", "commission", "swap", "fee")), Decimal(0)) for d in records), Decimal(0))
    result = total / risk
    if abs(result) > Decimal("999.99"):
        return None, "net_r_out_of_range"
    return {
        "external_ticket_id": str(next(iter(positions))),
        "import_source": "mt5",
        "symbol": next(iter(symbols)),
        "direction": "BUY" if first_type == BUY else "SELL",
        "open_time": local_time(opening_stamp, zone),
        "close_time": local_time(closing_stamp, zone),
        "entry_price": fixed(entry_value / opened, 6),
        "close_price": fixed(exit_value / exited, 6),
        "r_multiple": fixed(result, 2),
    }, None


def normalize_account(account: Any) -> dict[str, str | int]:
    login = positive_integer(value(account, "login"), "account identifier")
    server = str(value(account, "server", "")).strip()
    currency = str(value(account, "currency", "")).strip().upper()
    if not server or len(server) > 128 or not re.fullmatch(r"[A-Z0-9]{2,12}", currency):
        raise BridgeError("ACCOUNT_UNAVAILABLE", "The terminal account could not be identified.")
    return {"login": login, "server": server, "currency": currency}


def preview_terminal(mt5: Any, risk: Decimal, zone: ZoneInfo, since: datetime, now: datetime) -> dict[str, Any]:
    positions = mt5.positions_get()
    if positions is None:
        raise BridgeError("POSITIONS_UNAVAILABLE", "Open positions could not be checked. No orders were imported.")
    active_ids = {int(value(p, "identifier", value(p, "ticket", 0))) for p in positions}
    deals = mt5.history_deals_get(since.astimezone(UTC), now.astimezone(UTC))
    if deals is None:
        raise BridgeError("HISTORY_UNAVAILABLE", "The terminal did not return trade history.")
    if len(deals) > MAX_DEALS:
        raise BridgeError("HISTORY_TOO_LARGE", "Select a shorter date range to read terminal history.")
    candidates = sorted({int(value(d, "position_id", 0)) for d in deals if value(d, "type") in (BUY, SELL) and value(d, "entry") in (ENTRY_OUT, ENTRY_OUT_BY, ENTRY_INOUT) and int(value(d, "position_id", 0)) > 0})
    if len(candidates) > MAX_ROWS:
        raise BridgeError("TOO_MANY_POSITIONS", "Select a shorter range; at most 2000 closed positions are supported per preview.")
    warnings: dict[str, int] = defaultdict(int)
    # These unallocated charges are deliberately not distributed by guesswork.
    unallocated = sum(1 for d in deals if value(d, "type") not in (BUY, SELL) and int(value(d, "position_id", 0)) <= 0 and value(d, "type") != 2)
    if unallocated:
        warnings["unallocated_account_adjustments"] = unallocated
    rows = []
    for identifier in candidates:
        if identifier in active_ids:
            warnings["position_still_open"] += 1
            continue
        complete = mt5.history_deals_get(position=identifier)
        if complete is None:
            raise BridgeError("POSITION_HISTORY_UNAVAILABLE", "A complete position history could not be retrieved. Nothing was imported.")
        if len(complete) > MAX_DEALS:
            raise BridgeError("HISTORY_TOO_LARGE", "A position contains too many history records.")
        row, reason = position_to_row(complete, risk, zone, since_msc=int(since.timestamp() * 1000), until_msc=int(now.timestamp() * 1000))
        if row is not None:
            rows.append(row)
        elif reason:
            warnings[reason] += 1
    rows.sort(key=lambda row: (row["open_time"], int(row["external_ticket_id"])))
    return {"rows": rows, "warnings": [{"code": code, "count": count} for code, count in sorted(warnings.items())]}


def run(args: argparse.Namespace, mt5: Any) -> dict[str, Any]:
    terminal = Path(args.terminal)
    if not terminal.is_absolute() or terminal.suffix.lower() != ".exe" or not terminal.is_file():
        raise BridgeError("TERMINAL_NOT_FOUND", "Select an installed MT5 terminal executable.")
    try:
        zone = ZoneInfo(args.journal_timezone)
    except (ZoneInfoNotFoundError, ValueError):
        raise BridgeError("TIMEZONE_UNAVAILABLE", "The journal timezone is unavailable. Install the bridge timezone dependency.") from None
    if not mt5.initialize(str(terminal), timeout=15000):
        raise BridgeError("TERMINAL_CONNECTION_FAILED", "Open and log in to the selected MT5 terminal, then retry.")
    try:
        terminal_info = mt5.terminal_info()
        if terminal_info is None or not value(terminal_info, "connected", False):
            raise BridgeError("TERMINAL_OFFLINE", "The selected terminal is not connected to its broker.")
        reported_path = Path(str(value(terminal_info, "path", "")))
        if reported_path.resolve() != terminal.parent.resolve():
            raise BridgeError("TERMINAL_MISMATCH", "MT5 connected to a different terminal. No history was returned.")
        account = normalize_account(mt5.account_info())
        if args.expected_login is not None and account["login"] != args.expected_login:
            raise BridgeError("ACCOUNT_CHANGED", "The terminal account has changed. Reconnect the intended account before syncing.")
        if args.expected_server is not None and account["server"] != args.expected_server:
            raise BridgeError("ACCOUNT_CHANGED", "The terminal server has changed. Reconnect the intended account before syncing.")
        if args.check:
            return {"ok": True, "connected": True, "account": account}
        if args.risk_per_1r is None or args.since is None:
            raise BridgeError("PREVIEW_PARAMETERS_REQUIRED", "Preview requires a start date and a positive 1R baseline.")
        risk = risk_value(args.risk_per_1r)
        try:
            since = datetime.strptime(args.since, "%Y-%m-%d").replace(tzinfo=zone)
            if since.strftime("%Y-%m-%d") != args.since:
                raise ValueError
        except ValueError:
            raise BridgeError("INVALID_START_DATE", "Use a valid YYYY-MM-DD start date.") from None
        now = datetime.now(UTC)
        if since > now:
            raise BridgeError("INVALID_START_DATE", "The start date must not be in the future.")
        result = preview_terminal(mt5, risk, zone, since, now)
        # Detect a user switching the logged-in account while history was read.
        if normalize_account(mt5.account_info()) != account:
            raise BridgeError("ACCOUNT_CHANGED", "The terminal account changed during the read. Nothing was imported.")
        return {"ok": True, "connected": True, "account": account, "timezone": args.journal_timezone, **result}
    finally:
        mt5.shutdown()


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Read-only local MT5 history bridge. Emits only JSON.")
    parser.add_argument("--terminal", required=True)
    operation = parser.add_mutually_exclusive_group(required=True)
    operation.add_argument("--check", action="store_true")
    operation.add_argument("--preview", action="store_true")
    parser.add_argument("--risk-per-1r")
    parser.add_argument("--since")
    parser.add_argument("--journal-timezone", default="Asia/Kuala_Lumpur")
    parser.add_argument("--expected-login", type=int)
    parser.add_argument("--expected-server")
    args = parser.parse_args(argv)
    try:
        try:
            mt5 = importlib.import_module("MetaTrader5")
        except (ImportError, OSError):
            raise BridgeError("DEPENDENCY_MISSING", "Install the bridge dependencies with a supported 64-bit Windows Python.") from None
        result = run(args, mt5)
        status = 0
    except BridgeError as error:
        result = {"ok": False, "code": error.code, "message": str(error)}
        status = 1
    except Exception:
        # No exception repr or traceback: terminal records may contain amounts.
        result = {"ok": False, "code": "BRIDGE_READ_FAILED", "message": "The terminal read failed. No history was imported."}
        status = 1
    sys.stdout.write(json.dumps(result, ensure_ascii=True, separators=(",", ":")) + "\n")
    return status


if __name__ == "__main__":
    raise SystemExit(main())
