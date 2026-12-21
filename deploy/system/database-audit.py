#!/usr/bin/env python3

import argparse
import collections
import json
import re
import subprocess
import time
import unittest

DATABASE = "noscam"

COUNTERS = (
    "Questions",
    "Queries",
    "Connections",
    "Threads_created",
    "Created_tmp_tables",
    "Created_tmp_disk_tables",
    "Select_scan",
    "Select_full_join",
    "Sort_merge_passes",
    "Handler_read_rnd_next",
    "Handler_read_key",
    "Innodb_buffer_pool_read_requests",
    "Innodb_buffer_pool_reads",
    "Innodb_buffer_pool_wait_free",
    "Innodb_row_lock_waits",
    "Innodb_row_lock_time",
    "Aborted_connects",
    "Slow_queries",
    "Com_select",
    "Com_insert",
    "Com_update",
    "Com_delete",
)

GAUGES = (
    "Threads_connected",
    "Threads_running",
    "Max_used_connections",
    "Innodb_buffer_pool_pages_free",
    "Innodb_buffer_pool_pages_total",
    "Uptime",
)

def query(sql):
    # Only predefined read-only metadata queries.
    result = subprocess.run(
        [
            "mariadb",
            "--batch",
            "--raw",
            "--skip-column-names",
            "--connect-timeout=3",
            "--database=" + DATABASE,
            "--execute=" + sql,
        ],
        capture_output=True,
        text=True,
        timeout=20,
        check=True,
    )

    return [
        line.split("\t")
        for line in result.stdout.splitlines()
        if line
    ]

def quote_identifier(name):
    if not re.fullmatch(r"[A-Za-z0-9_]+", name):
        raise ValueError("Unsupported SQL identifier")

    return "`" + name + "`"

def status():
    names = COUNTERS + GAUGES

    quoted = ",".join(
        "'" + name + "'" for name in names
    )

    rows = query(
        "SHOW GLOBAL STATUS WHERE Variable_name IN ("
        + quoted + ")"
    )

    return {
        key.lower(): int(value)
        for key, value in rows
        if value.isdigit()
    }

def counter_delta(before, after):
    if after.get("uptime", 0) < before.get("uptime", 0):
        raise RuntimeError("MariaDB restarted during sample")

    result = {}

    for name in COUNTERS:
        key = name.lower()

        if key not in before or key not in after:
            continue

        difference = after[key] - before[key]

        if difference < 0:
            raise RuntimeError(
                "Counter reset: " + key
            )

        result[key] = difference

    return result

def percentage(numerator, denominator):
    if denominator <= 0:
        return None

    return round(numerator / denominator * 100, 4)

def index_candidates(indexes):
    result = []

    for table, items in sorted(indexes.items()):
        for name, item in sorted(items.items()):
            if not item["non_unique"]:
                continue

            if item["type"] != "BTREE":
                continue

            columns = item["columns"]

            for other_name, other in sorted(items.items()):
                if name == other_name:
                    continue

                if other["type"] != "BTREE":
                    continue

                other_columns = other["columns"]

                if len(other_columns) < len(columns):
                    continue

                if other_columns[:len(columns)] != columns:
                    continue

                # Avoid reporting both sides of equal
                # non-unique indexes as redundant.
                if (
                    len(other_columns) == len(columns)
                    and other["non_unique"]
                    and other_name > name
                ):
                    continue

                result.append({
                    "table": table,
                    "index": name,
                    "covered_by": other_name,
                    "columns": columns,
                    "exact_columns": (
                        columns == other_columns
                    ),
                    "action": "REVIEW_ONLY",
                })

                break

    return result

def table_inventory():
    rows = query("""
        SELECT
            TABLE_NAME,
            ENGINE,
            COALESCE(TABLE_ROWS, 0),
            COALESCE(DATA_LENGTH, 0),
            COALESCE(INDEX_LENGTH, 0),
            COALESCE(DATA_FREE, 0)
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_TYPE = 'BASE TABLE'
        ORDER BY DATA_LENGTH + INDEX_LENGTH DESC
    """)

    return [
        {
            "table": row[0],
            "engine": row[1],
            "estimated_rows": int(row[2]),
            "data_bytes": int(row[3]),
            "index_bytes": int(row[4]),
            "data_free_bytes": int(row[5]),
        }
        for row in rows
    ]

def index_inventory():
    rows = query("""
        SELECT
            TABLE_NAME,
            INDEX_NAME,
            NON_UNIQUE,
            INDEX_TYPE,
            SEQ_IN_INDEX,
            COALESCE(COLUMN_NAME, ''),
            COALESCE(SUB_PART, 0),
            COALESCE(COLLATION, '')
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
        ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX
    """)

    indexes = {}

    for row in rows:
        table, name = row[:2]

        item = indexes.setdefault(
            table, {}
        ).setdefault(name, {
            "non_unique": bool(int(row[2])),
            "type": row[3],
            "columns": [],
        })

        item["columns"].append([
            row[5],
            int(row[6]),
            row[7],
        ])

    return indexes

def foreign_keys():
    rows = query("""
        SELECT
            TABLE_NAME,
            CONSTRAINT_NAME,
            COLUMN_NAME,
            ORDINAL_POSITION,
            REFERENCED_TABLE_NAME,
            REFERENCED_COLUMN_NAME
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE()
          AND REFERENCED_TABLE_NAME IS NOT NULL
        ORDER BY
            TABLE_NAME,
            CONSTRAINT_NAME,
            ORDINAL_POSITION
    """)

    return [
        {
            "table": row[0],
            "constraint": row[1],
            "column": row[2],
            "position": int(row[3]),
            "referenced_table": row[4],
            "referenced_column": row[5],
        }
        for row in rows
    ]

def server_variables():
    names = (
        "performance_schema",
        "slow_query_log",
        "long_query_time",
        "innodb_buffer_pool_size",
        "max_connections",
        "thread_cache_size",
        "table_open_cache",
        "tmp_table_size",
        "max_heap_table_size",
        "query_cache_type",
        "query_cache_size",
    )

    values = ",".join(
        "'" + name + "'" for name in names
    )

    return dict(query(
        "SHOW GLOBAL VARIABLES "
        "WHERE Variable_name IN (" + values + ")"
    ))

def digest_summary(variables):
    if variables.get(
        "performance_schema", ""
    ).upper() != "ON":
        return {
            "available": False,
            "reason": "performance_schema disabled",
        }

    try:
        # Do not retrieve SQL text, parameter values,
        # usernames, customer data or credentials.
        rows = query("""
            SELECT
                DIGEST,
                COUNT_STAR,
                SUM_TIMER_WAIT,
                SUM_ROWS_EXAMINED,
                SUM_ROWS_SENT,
                SUM_NO_INDEX_USED,
                SUM_NO_GOOD_INDEX_USED
            FROM performance_schema
                .events_statements_summary_by_digest
            WHERE SCHEMA_NAME = DATABASE()
              AND DIGEST IS NOT NULL
            ORDER BY SUM_TIMER_WAIT DESC
            LIMIT 20
        """)

        return {
            "available": True,
            "entries": [
                {
                    "digest": row[0],
                    "executions": int(row[1]),
                    "total_time_ms": round(
                        int(row[2]) / 1_000_000_000,
                        3,
                    ),
                    "rows_examined": int(row[3]),
                    "rows_sent": int(row[4]),
                    "no_index_used": int(row[5]),
                    "no_good_index_used": int(row[6]),
                }
                for row in rows
            ],
        }

    except (
        subprocess.SubprocessError,
        ValueError,
    ):
        return {
            "available": False,
            "reason": "digest statistics unavailable",
        }

def explain_queries(indexes):
    results = []

    # Synthetic read-only queries for infrastructure
    # tables. Never execute the SELECT itself.
    templates = [
        (
            "cache",
            {"expiration"},
            "SELECT `key` FROM `cache` "
            "WHERE expiration <= 1 LIMIT 500",
        ),
        (
            "cache_locks",
            {"expiration"},
            "SELECT `key` FROM `cache_locks` "
            "WHERE expiration <= 1 LIMIT 500",
        ),
        (
            "jobs",
            {"queue", "reserved_at", "available_at", "id"},
            "SELECT id FROM jobs "
            "WHERE queue = 'default' "
            "AND reserved_at IS NULL "
            "AND available_at <= 1 "
            "ORDER BY id LIMIT 1",
        ),
        (
            "sessions",
            {"last_activity"},
            "SELECT id FROM sessions "
            "WHERE last_activity <= 1 LIMIT 500",
        ),
    ]

    for table, required, sql in templates:
        if table not in indexes:
            continue

        rows = query(
            "SHOW COLUMNS FROM "
            + quote_identifier(table)
        )

        columns = {row[0] for row in rows}

        if not required.issubset(columns):
            continue

        plan = query("EXPLAIN " + sql)

        results.append({
            "table": table,
            "synthetic_query": sql,
            "explain": plan,
            "executed_select": False,
        })

    return results

def audit(seconds):
    variables = server_variables()
    tables = table_inventory()
    indexes = index_inventory()
    candidates = index_candidates(indexes)

    print(
        "Metadata inventory complete:",
        len(tables),
        "tables",
        flush=True,
    )

    print(
        "Sampling database counters:",
        seconds,
        "seconds",
        flush=True,
    )

    start = time.monotonic()
    before = status()

    time.sleep(seconds)

    after = status()
    elapsed = time.monotonic() - start

    delta = counter_delta(before, after)

    return {
        "database": DATABASE,
        "sample_seconds": round(elapsed, 3),
        "variables": variables,
        "table_count": len(tables),
        "data_bytes": sum(
            t["data_bytes"] for t in tables
        ),
        "index_bytes": sum(
            t["index_bytes"] for t in tables
        ),
        "tables": tables,
        "indexes": indexes,
        "foreign_keys": foreign_keys(),
        "index_review_candidates": candidates,
        "counter_delta": delta,
        "gauges_before": {
            k: before.get(k.lower())
            for k in GAUGES
        },
        "gauges_after": {
            k: after.get(k.lower())
            for k in GAUGES
        },
        "questions_per_second": round(
            delta.get("questions", 0) / elapsed,
            3,
        ),
        "disk_temp_table_percent": percentage(
            delta.get("created_tmp_disk_tables", 0),
            delta.get("created_tmp_tables", 0),
        ),
        "buffer_pool_physical_read_percent": percentage(
            delta.get("innodb_buffer_pool_reads", 0),
            delta.get(
                "innodb_buffer_pool_read_requests", 0
            ),
        ),
        "statement_digests": digest_summary(variables),
        "infrastructure_explain": explain_queries(
            indexes
        ),
        "database_mutations": False,
    }

class AuditTests(unittest.TestCase):

    def index(self, columns, unique=False):
        return {
            "non_unique": not unique,
            "type": "BTREE",
            "columns": [
                [name, 0, "A"]
                for name in columns
            ],
        }

    def test_exact_duplicate(self):
        data = {
            "example": {
                "unique_ab": self.index(
                    ["a", "b"], True
                ),
                "index_ab": self.index(
                    ["a", "b"]
                ),
            }
        }

        result = index_candidates(data)

        self.assertEqual(len(result), 1)
        self.assertTrue(result[0]["exact_columns"])

    def test_left_prefix(self):
        data = {
            "example": {
                "idx_a": self.index(["a"]),
                "idx_ab": self.index(["a", "b"]),
            }
        }

        result = index_candidates(data)

        self.assertEqual(len(result), 1)
        self.assertEqual(result[0]["index"], "idx_a")

    def test_different_column_order(self):
        data = {
            "example": {
                "idx_ab": self.index(["a", "b"]),
                "idx_ba": self.index(["b", "a"]),
            }
        }

        self.assertEqual(index_candidates(data), [])

    def test_unique_index_preserved(self):
        data = {
            "example": {
                "unique_a": self.index(["a"], True),
                "idx_ab": self.index(["a", "b"]),
            }
        }

        self.assertEqual(index_candidates(data), [])

    def test_equal_nonunique_indexes(self):
        data = {
            "example": {
                "idx_a": self.index(["a"]),
                "idx_b": self.index(["a"]),
            }
        }

        self.assertEqual(
            len(index_candidates(data)), 1
        )

    def test_prefix_length_difference(self):
        first = self.index(["a"])
        second = self.index(["a"])

        first["columns"][0][1] = 10

        data = {
            "example": {
                "first": first,
                "second": second,
            }
        }

        self.assertEqual(index_candidates(data), [])

    def test_counter_delta(self):
        self.assertEqual(
            counter_delta(
                {"questions": 100, "uptime": 50},
                {"questions": 120, "uptime": 60},
            ),
            {"questions": 20},
        )

    def test_counter_reset(self):
        with self.assertRaises(RuntimeError):
            counter_delta(
                {"questions": 100, "uptime": 50},
                {"questions": 1, "uptime": 60},
            )

    def test_server_restart(self):
        with self.assertRaises(RuntimeError):
            counter_delta(
                {"uptime": 100},
                {"uptime": 1},
            )

    def test_zero_denominator(self):
        self.assertIsNone(percentage(0, 0))

    def test_percentage(self):
        self.assertEqual(percentage(1, 4), 25.0)

    def test_identifier(self):
        self.assertEqual(
            quote_identifier("cache_locks"),
            "`cache_locks`",
        )

        with self.assertRaises(ValueError):
            quote_identifier("invalid;")

def main():
    parser = argparse.ArgumentParser()

    parser.add_argument(
        "--self-test",
        action="store_true",
    )

    parser.add_argument(
        "--seconds",
        type=int,
        default=60,
    )

    args = parser.parse_args()

    if args.self_test:
        suite = unittest.defaultTestLoader.loadTestsFromTestCase(
            AuditTests
        )

        result = unittest.TextTestRunner(
            verbosity=2
        ).run(suite)

        raise SystemExit(
            0 if result.wasSuccessful() else 1
        )

    if not 10 <= args.seconds <= 300:
        parser.error(
            "--seconds must be between 10 and 300"
        )

    print(json.dumps(
        audit(args.seconds),
        indent=2,
        ensure_ascii=False,
    ))

if __name__ == "__main__":
    main()
