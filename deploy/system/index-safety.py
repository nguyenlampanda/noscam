#!/usr/bin/env python3

import argparse
import json
import re
import subprocess
import unittest
from pathlib import Path

CANDIDATES = (
    (
        "social_orders",
        "social_orders_social_provider_id_provider_order_id_index",
        "social_orders_provider_order_unique",
    ),
    (
        "community_feedbacks",
        "community_feedback_lookup",
        "community_feedback_unique_source",
    ),
    (
        "entity_relations",
        "entity_relations_entity_id_index",
        "entity_relations_report_unique",
    ),
)

def identifier(value):
    if not re.fullmatch(r"[A-Za-z0-9_]+", value):
        raise ValueError("Invalid SQL identifier")

    return "`" + value + "`"

def query(sql):
    result = subprocess.run(
        [
            "mariadb",
            "--batch",
            "--raw",
            "--skip-column-names",
            "--connect-timeout=3",
            "--database=noscam",
            "--execute=" + sql,
        ],
        capture_output=True,
        text=True,
        check=True,
        timeout=20,
    )

    return [
        line.split("\t")
        for line in result.stdout.splitlines()
        if line
    ]

def index_rows(table):
    identifier(table)

    rows = query("""
        SELECT
            INDEX_NAME,
            NON_UNIQUE,
            INDEX_TYPE,
            SEQ_IN_INDEX,
            COALESCE(COLUMN_NAME, ''),
            COALESCE(SUB_PART, 0),
            COALESCE(COLLATION, ''),
            IGNORED
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = '%s'
        ORDER BY INDEX_NAME, SEQ_IN_INDEX
    """ % table)

    indexes = {}

    for row in rows:
        item = indexes.setdefault(
            row[0],
            {
                "non_unique": bool(int(row[1])),
                "type": row[2],
                "ignored": row[7].upper() == "YES",
                "columns": [],
            },
        )

        item["columns"].append({
            "name": row[4],
            "prefix": int(row[5]),
            "direction": row[6],
        })

    return indexes

def structural_check(candidate, replacement):
    reasons = []

    if not candidate["non_unique"]:
        reasons.append("candidate_is_unique")

    if candidate["type"] != "BTREE":
        reasons.append("candidate_not_btree")

    if replacement["type"] != "BTREE":
        reasons.append("replacement_not_btree")

    if replacement["ignored"]:
        reasons.append("replacement_ignored")

    if candidate["ignored"]:
        reasons.append("candidate_already_ignored")

    cols = candidate["columns"]
    other = replacement["columns"]

    if not cols:
        reasons.append("empty_index")

    if other[:len(cols)] != cols:
        reasons.append("column_definition_mismatch")

    for column in cols:
        if not column["name"]:
            reasons.append("unsupported_expression")

        if column["prefix"]:
            reasons.append("prefix_index_requires_review")

        if column["direction"] != "A":
            reasons.append("nonascending_index_requires_review")

    return {
        "structural_match": not reasons,
        "exact_columns": cols == other,
        "reasons": sorted(set(reasons)),
    }

def foreign_keys(table):
    identifier(table)

    rows = query("""
        SELECT
            TABLE_SCHEMA,
            TABLE_NAME,
            CONSTRAINT_NAME,
            COLUMN_NAME,
            ORDINAL_POSITION,
            REFERENCED_TABLE_SCHEMA,
            REFERENCED_TABLE_NAME,
            REFERENCED_COLUMN_NAME
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE REFERENCED_TABLE_NAME IS NOT NULL
          AND (
              (
                  TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = '%s'
              )
              OR
              (
                  REFERENCED_TABLE_SCHEMA = DATABASE()
                  AND REFERENCED_TABLE_NAME = '%s'
              )
          )
        ORDER BY
            TABLE_SCHEMA,
            TABLE_NAME,
            CONSTRAINT_NAME,
            ORDINAL_POSITION
    """ % (table, table))

    groups = {}

    for row in rows:
        key = tuple(row[:3])

        item = groups.setdefault(
            key,
            {
                "schema": row[0],
                "table": row[1],
                "constraint": row[2],
                "columns": [],
                "referenced_schema": row[5],
                "referenced_table": row[6],
                "referenced_columns": [],
            },
        )

        item["columns"].append(row[3])
        item["referenced_columns"].append(row[7])

    return list(groups.values())

def supports_columns(index, names):
    if index["type"] != "BTREE":
        return False

    if index["ignored"]:
        return False

    columns = index["columns"][:len(names)]

    return (
        len(columns) == len(names)
        and [c["name"] for c in columns] == names
        and all(
            c["prefix"] == 0
            and c["direction"] == "A"
            for c in columns
        )
    )

def check_foreign_keys(table, candidate, indexes, keys):
    results = []

    for key in keys:
        requirements = []

        if (
            key["schema"] == "noscam"
            and key["table"] == table
        ):
            requirements.append(
                ("outgoing", key["columns"])
            )

        if (
            key["referenced_schema"] == "noscam"
            and key["referenced_table"] == table
        ):
            requirements.append(
                (
                    "incoming",
                    key["referenced_columns"],
                )
            )

        for direction, columns in requirements:
            alternatives = [
                name
                for name, index in indexes.items()
                if name != candidate
                and supports_columns(index, columns)
            ]

            results.append({
                "constraint": key["constraint"],
                "direction": direction,
                "columns": columns,
                "alternative_indexes": alternatives,
                "alternative_available": bool(
                    alternatives
                ),
            })

    return results

def source_references(repo, index):
    result = subprocess.run(
        [
            "git",
            "-C",
            str(repo),
            "grep",
            "-n",
            "-F",
            "-e",
            index,
            "--",
            "noscam-backend",
        ],
        capture_output=True,
        text=True,
    )

    if result.returncode not in (0, 1):
        raise RuntimeError("Git source search failed")

    references = []

    for line in result.stdout.splitlines():
        parts = line.split(":", 2)

        if len(parts) != 3:
            continue

        path, number, content = parts

        references.append({
            "path": path,
            "line": number,
            "migration": (
                "/database/migrations/" in path
            ),
        })

    return references

def source_hint_inventory(repo):
    result = subprocess.run(
        [
            "git",
            "-C",
            str(repo),
            "grep",
            "-n",
            "-i",
            "-E",
            "-e",
            (
                "forceIndex|useIndex|ignoreIndex|"
                "FORCE[[:space:]]+INDEX|"
                "USE[[:space:]]+INDEX|"
                "IGNORE[[:space:]]+INDEX"
            ),
            "--",
            "noscam-backend/app",
            "noscam-backend/routes",
            "noscam-backend/database",
        ],
        capture_output=True,
        text=True,
    )

    if result.returncode not in (0, 1):
        raise RuntimeError("Index hint search failed")

    return [
        ":".join(line.split(":", 2)[:2])
        for line in result.stdout.splitlines()
    ]

def sql_plan(table, name, candidate):
    columns = ", ".join(
        identifier(c["name"])
        for c in candidate["columns"]
    )

    table_sql = identifier(table)
    index_sql = identifier(name)

    return {
        "drop_candidate": (
            "ALTER TABLE " + table_sql
            + " DROP INDEX " + index_sql + ";"
        ),
        "restore_candidate": (
            "ALTER TABLE " + table_sql
            + " ADD INDEX " + index_sql
            + " (" + columns + ") USING BTREE;"
        ),
        "execution_authorized": False,
    }

def inspect(repo):
    reports = []

    hints = source_hint_inventory(repo)

    for table, name, replacement in CANDIDATES:
        indexes = index_rows(table)

        if name not in indexes:
            raise RuntimeError(
                "Candidate missing: " + name
            )

        if replacement not in indexes:
            raise RuntimeError(
                "Replacement missing: " + replacement
            )

        candidate = indexes[name]
        other = indexes[replacement]

        structural = structural_check(
            candidate, other
        )

        keys = foreign_keys(table)

        dependencies = check_foreign_keys(
            table,
            name,
            indexes,
            keys,
        )

        references = source_references(
            repo, name
        )

        runtime_refs = [
            ref for ref in references
            if not ref["migration"]
        ]

        fk_ok = all(
            item["alternative_available"]
            for item in dependencies
        )

        eligible = (
            structural["structural_match"]
            and structural["exact_columns"]
            and fk_ok
            and not runtime_refs
            and not hints
        )

        report = {
            "table": table,
            "candidate": name,
            "replacement": replacement,
            "candidate_definition": candidate,
            "replacement_definition": other,
            "structural": structural,
            "foreign_key_checks": dependencies,
            "foreign_key_alternatives_available": fk_ok,
            "source_references": references,
            "runtime_reference_count": len(
                runtime_refs
            ),
            "eligible_for_isolated_rehearsal": eligible,
            "production_drop_authorized": False,
        }

        if eligible:
            report["proposed_sql"] = sql_plan(
                table,
                name,
                candidate,
            )

        reports.append(report)

    return {
        "database": "noscam",
        "index_hint_locations": hints,
        "candidates": reports,
        "production_schema_changed": False,
        "production_data_changed": False,
    }

class SafetyTests(unittest.TestCase):

    def index(
        self,
        columns,
        unique=False,
        ignored=False,
        kind="BTREE",
    ):
        return {
            "non_unique": not unique,
            "type": kind,
            "ignored": ignored,
            "columns": [
                {
                    "name": c,
                    "prefix": 0,
                    "direction": "A",
                }
                for c in columns
            ],
        }

    def test_exact_duplicate(self):
        result = structural_check(
            self.index(["a", "b"]),
            self.index(["a", "b"], unique=True),
        )

        self.assertTrue(
            result["structural_match"]
        )
        self.assertTrue(result["exact_columns"])

    def test_left_prefix(self):
        result = structural_check(
            self.index(["a"]),
            self.index(["a", "b"]),
        )

        self.assertTrue(
            result["structural_match"]
        )
        self.assertFalse(result["exact_columns"])

    def test_unique_candidate_rejected(self):
        result = structural_check(
            self.index(["a"], unique=True),
            self.index(["a", "b"]),
        )

        self.assertFalse(
            result["structural_match"]
        )

    def test_ignored_replacement(self):
        result = structural_check(
            self.index(["a"]),
            self.index(["a"], ignored=True),
        )

        self.assertFalse(
            result["structural_match"]
        )

    def test_wrong_column_order(self):
        result = structural_check(
            self.index(["a", "b"]),
            self.index(["b", "a"]),
        )

        self.assertFalse(
            result["structural_match"]
        )

    def test_prefix_length(self):
        first = self.index(["a"])
        second = self.index(["a"])

        first["columns"][0]["prefix"] = 10

        self.assertFalse(
            structural_check(
                first, second
            )["structural_match"]
        )

    def test_non_btree(self):
        result = structural_check(
            self.index(["a"]),
            self.index(["a"], kind="HASH"),
        )

        self.assertFalse(
            result["structural_match"]
        )

    def test_descending_index(self):
        first = self.index(["a"])
        second = self.index(["a"])

        first["columns"][0]["direction"] = "D"
        second["columns"][0]["direction"] = "D"

        self.assertFalse(
            structural_check(
                first, second
            )["structural_match"]
        )

    def test_fk_prefix_supported(self):
        self.assertTrue(
            supports_columns(
                self.index(["a", "b"]),
                ["a"],
            )
        )

    def test_fk_wrong_order(self):
        self.assertFalse(
            supports_columns(
                self.index(["b", "a"]),
                ["a"],
            )
        )

    def test_fk_ignored_index(self):
        self.assertFalse(
            supports_columns(
                self.index(["a"], ignored=True),
                ["a"],
            )
        )

    def test_fk_missing_alternative(self):
        indexes = {
            "candidate": self.index(["a"]),
            "other": self.index(["b"]),
        }

        keys = [{
            "schema": "noscam",
            "table": "example",
            "constraint": "example_fk",
            "columns": ["a"],
            "referenced_schema": "noscam",
            "referenced_table": "parent",
            "referenced_columns": ["id"],
        }]

        result = check_foreign_keys(
            "example",
            "candidate",
            indexes,
            keys,
        )

        self.assertFalse(
            result[0]["alternative_available"]
        )

    def test_fk_alternative_exists(self):
        indexes = {
            "candidate": self.index(["a"]),
            "other": self.index(["a", "b"]),
        }

        keys = [{
            "schema": "noscam",
            "table": "example",
            "constraint": "example_fk",
            "columns": ["a"],
            "referenced_schema": "noscam",
            "referenced_table": "parent",
            "referenced_columns": ["id"],
        }]

        result = check_foreign_keys(
            "example",
            "candidate",
            indexes,
            keys,
        )

        self.assertTrue(
            result[0]["alternative_available"]
        )

    def test_sql_plan_not_authorized(self):
        result = sql_plan(
            "example",
            "idx_a",
            self.index(["a"]),
        )

        self.assertFalse(
            result["execution_authorized"]
        )

        self.assertIn(
            "DROP INDEX `idx_a`",
            result["drop_candidate"],
        )

        self.assertIn(
            "ADD INDEX `idx_a`",
            result["restore_candidate"],
        )

    def test_identifier_rejected(self):
        with self.assertRaises(ValueError):
            identifier("invalid;")

def main():
    parser = argparse.ArgumentParser()

    parser.add_argument(
        "--self-test",
        action="store_true",
    )

    parser.add_argument(
        "--repo",
        default="/opt/noscam-source",
    )

    args = parser.parse_args()

    if args.self_test:
        suite = (
            unittest.defaultTestLoader
            .loadTestsFromTestCase(SafetyTests)
        )

        result = unittest.TextTestRunner(
            verbosity=2
        ).run(suite)

        raise SystemExit(
            0 if result.wasSuccessful() else 1
        )

    print(json.dumps(
        inspect(Path(args.repo)),
        indent=2,
        ensure_ascii=False,
    ))

if __name__ == "__main__":
    main()
