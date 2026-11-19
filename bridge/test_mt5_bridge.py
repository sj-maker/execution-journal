"""Synthetic-only MT5 bridge tests. No terminal, credentials or user history."""
from argparse import Namespace
from datetime import datetime, timezone
from decimal import Decimal
import importlib.util
from pathlib import Path
import tempfile
import unittest
from zoneinfo import ZoneInfo

SPEC = importlib.util.spec_from_file_location("mt5_bridge", Path(__file__).with_name("mt5_bridge.py"))
bridge = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(bridge)
ZONE = ZoneInfo("Asia/Kuala_Lumpur")
STAMP = 1704067200000  # 2024-01-01 00:00 UTC


def deal(ticket, *, position=111, entry=0, side=0, volume=1, price=100,
         time_msc=None, profit=0, commission=0, swap=0, fee=0, symbol="NAS100.cash"):
    return dict(ticket=ticket, position_id=position, entry=entry, type=side,
                volume=volume, price=price, time_msc=time_msc or STAMP + ticket * 1000,
                profit=profit, commission=commission, swap=swap, fee=fee, symbol=symbol)


def ordinary():
    return [deal(1, commission=-2, fee=-1), deal(2, entry=1, side=1, price=102, profit=200, commission=-2, swap=-5)]


class BridgeTests(unittest.TestCase):
    def row(self, records, **kwargs):
        return bridge.position_to_row(records, Decimal(100), ZONE, **kwargs)

    def test_net_costs_entry_and_exit_included_without_leaking_amounts(self):
        row, reason = self.row(ordinary())
        self.assertIsNone(reason)
        self.assertEqual(row["r_multiple"], "1.90")
        self.assertEqual(row["external_ticket_id"], "111")
        self.assertEqual(set(row), {"external_ticket_id", "import_source", "symbol", "direction", "open_time", "close_time", "entry_price", "close_price", "r_multiple"})

    def test_weighted_entry_exit_and_partial_closes(self):
        records = [deal(1, volume=.3, price=100, commission=-1),
                   deal(2, volume=.7, price=110, commission=-1),
                   deal(3, entry=1, side=1, volume=.25, price=120, profit=100),
                   deal(4, entry=1, side=1, volume=.75, price=130, profit=200)]
        row, reason = self.row(records)
        self.assertIsNone(reason)
        self.assertEqual(row["entry_price"], "107.000000")
        self.assertEqual(row["close_price"], "127.500000")
        self.assertEqual(row["r_multiple"], "2.98")

    def test_sell_direction_and_out_by(self):
        row, reason = self.row([deal(1, side=1), deal(2, side=0, entry=3, price=99, profit=100)])
        self.assertEqual(row["direction"], "SELL")
        self.assertIsNone(reason)

    def test_decimal_volume_not_float_epsilon(self):
        row, reason = self.row([deal(1, volume=.1), deal(2, volume=.2), deal(3, volume=.3, side=1, entry=1)])
        self.assertIsNone(reason)
        self.assertEqual(row["r_multiple"], "0.00")

    def test_timezone_converted_from_utc_not_host_timezone(self):
        row, _ = self.row(ordinary())
        self.assertEqual(row["open_time"], "2024-01-01 08:00:01")
        self.assertEqual(row["close_time"], "2024-01-01 08:00:02")

    def test_open_positions_are_excluded(self):
        self.assertEqual(self.row(ordinary(), active=True), (None, "position_still_open"))
        self.assertEqual(self.row([deal(1), deal(2, side=1, entry=1, volume=.5)])[1], "position_not_fully_closed")

    def test_reversals_not_guessed(self):
        self.assertEqual(self.row([deal(1), deal(2, side=1, entry=2, volume=2)])[1], "reversal_not_supported")

    def test_missing_history_is_excluded(self):
        self.assertEqual(self.row([deal(2, side=1, entry=1)])[1], "opening_deal_missing")
        self.assertEqual(self.row([deal(1, volume=.5), deal(2, side=1, entry=1, volume=1)])[1], "opening_volume_missing")

    def test_duplicate_deals_and_mixed_positions_rejected(self):
        self.assertEqual(self.row([deal(1), deal(1), deal(2, side=1, entry=1)])[1], "duplicate_deal_history")
        self.assertEqual(self.row([deal(1), deal(2, position=222, side=1, entry=1)])[1], "mixed_position_identifiers")

    def test_range_uses_close_time_and_can_include_earlier_open(self):
        row, _ = self.row(ordinary(), since_msc=STAMP + 1500)
        self.assertIsNotNone(row)
        self.assertEqual(self.row(ordinary(), since_msc=STAMP + 3000)[1], "outside_selected_range")
        self.assertEqual(self.row(ordinary(), until_msc=STAMP + 1500)[1], "outside_selected_range")

    def test_half_up_rounding_and_negative_zero(self):
        self.assertEqual(bridge.fixed(Decimal("1.005"), 2), "1.01")
        self.assertEqual(bridge.fixed(Decimal("-1.005"), 2), "-1.01")
        self.assertEqual(bridge.fixed(Decimal("-.001"), 2), "0.00")

    def test_inconsistent_symbols_rejected(self):
        self.assertEqual(self.row([deal(1), deal(2, side=1, entry=1, symbol="EURUSD")])[1], "inconsistent_position_symbol")

    def test_bad_values_and_overflow_cannot_escape(self):
        for raw in ("NaN", "Infinity", True, [], None):
            with self.assertRaises(bridge.BridgeError):
                bridge.risk_value(raw)
        for raw in ("0", "-1", "1000000001"):
            with self.assertRaises(bridge.BridgeError):
                bridge.risk_value(raw)
        self.assertEqual(self.row([deal(1), deal(2, entry=1, side=1, profit=1000000)])[1], "net_r_out_of_range")

    def test_account_projection_is_allowlisted(self):
        account = bridge.normalize_account({"login": 1234, "server": "Test-Server", "currency": "USD", "balance": 12345678})
        self.assertEqual(account, {"login": 1234, "server": "Test-Server", "currency": "USD"})

    def test_preview_reads_complete_lifetimes_and_excludes_active(self):
        class Fake:
            calls = []
            def positions_get(self):
                return [{"identifier": 222}]
            def history_deals_get(self, *args, **kwargs):
                self.calls.append((args, kwargs))
                if kwargs:
                    return ordinary()
                return [deal(2, entry=1, side=1), deal(3, position=222, entry=1, side=1)]
        fake = Fake()
        result = bridge.preview_terminal(fake, Decimal(100), ZONE,
                                         datetime(2024, 1, 1, tzinfo=timezone.utc),
                                         datetime(2024, 2, 1, tzinfo=timezone.utc))
        self.assertEqual(len(result["rows"]), 1)
        self.assertEqual(result["warnings"], [{"code": "position_still_open", "count": 1}])
        self.assertEqual(fake.calls[1][1], {"position": 111})

    def test_unallocated_fees_are_warned_not_guessed(self):
        class Fake:
            def positions_get(self):
                return []
            def history_deals_get(self, *args, **kwargs):
                return ordinary() if kwargs else [deal(2, entry=1, side=1), {"type": 7, "position_id": 0, "profit": -20}]
        result = bridge.preview_terminal(Fake(), Decimal(100), ZONE,
                                         datetime(2024, 1, 1, tzinfo=timezone.utc),
                                         datetime(2024, 2, 1, tzinfo=timezone.utc))
        self.assertIn({"code": "unallocated_account_adjustments", "count": 1}, result["warnings"])
        self.assertEqual(result["rows"][0]["r_multiple"], "1.90")

    def test_history_failure_is_not_an_empty_success(self):
        class Fake:
            def positions_get(self): return []
            def history_deals_get(self, *args, **kwargs): return None
        with self.assertRaises(bridge.BridgeError):
            bridge.preview_terminal(Fake(), Decimal(100), ZONE, datetime(2024, 1, 1, tzinfo=timezone.utc), datetime(2024, 2, 1, tzinfo=timezone.utc))

    def test_expected_account_guard_and_shutdown(self):
        with tempfile.TemporaryDirectory() as directory:
            executable = Path(directory) / "terminal64.exe"
            executable.write_bytes(b"synthetic placeholder, never executed")
            class Fake:
                stopped = False
                init_args = None
                def initialize(self, *args, **kwargs):
                    self.init_args = (args, kwargs)
                    return True
                def terminal_info(self):
                    return {"connected": True, "path": directory}
                def account_info(self):
                    return {"login": 123, "server": "Broker-Test", "currency": "USD", "equity": 9999999}
                def shutdown(self):
                    self.stopped = True
            args = Namespace(terminal=str(executable.resolve()), journal_timezone="Asia/Kuala_Lumpur", check=True,
                             expected_login=999, expected_server="Broker-Test")
            fake = Fake()
            with self.assertRaises(bridge.BridgeError) as failure:
                bridge.run(args, fake)
            self.assertEqual(failure.exception.code, "ACCOUNT_CHANGED")
            self.assertTrue(fake.stopped)
            self.assertEqual(set(fake.init_args[1]), {"timeout"}, "No login/password/server parameters can be passed to initialize")
            args.expected_login = 123
            projected = bridge.run(args, Fake())
            self.assertEqual(set(projected["account"]), {"login", "server", "currency"})

    def test_mid_read_account_switch_discards_entire_preview(self):
        with tempfile.TemporaryDirectory() as directory:
            executable = Path(directory) / "terminal64.exe"
            executable.write_bytes(b"synthetic placeholder, never executed")
            class Fake:
                reads = 0
                stopped = False
                def initialize(self, *args, **kwargs): return True
                def terminal_info(self): return {"connected": True, "path": directory}
                def account_info(self):
                    self.reads += 1
                    return {"login": 123 if self.reads == 1 else 456, "server": "Broker-Test", "currency": "USD"}
                def positions_get(self): return []
                def history_deals_get(self, *args, **kwargs): return []
                def shutdown(self): self.stopped = True
            args = Namespace(terminal=str(executable.resolve()), journal_timezone="Asia/Kuala_Lumpur", check=False,
                             expected_login=123, expected_server="Broker-Test", risk_per_1r="100", since="2024-01-01")
            fake = Fake()
            with self.assertRaises(bridge.BridgeError) as failure:
                bridge.run(args, fake)
            self.assertEqual(failure.exception.code, "ACCOUNT_CHANGED")
            self.assertTrue(fake.stopped)

    def test_too_many_positions_fails_before_partial_output(self):
        class Fake:
            def positions_get(self): return []
            def history_deals_get(self, *args, **kwargs):
                return [deal(i + 1, entry=1, side=1, position=i + 1) for i in range(2001)]
        with self.assertRaises(bridge.BridgeError) as failure:
            bridge.preview_terminal(Fake(), Decimal(100), ZONE, datetime(2024, 1, 1, tzinfo=timezone.utc), datetime(2024, 2, 1, tzinfo=timezone.utc))
        self.assertEqual(failure.exception.code, "TOO_MANY_POSITIONS")


if __name__ == "__main__":
    unittest.main(verbosity=2)
