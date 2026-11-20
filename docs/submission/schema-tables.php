<?php

declare(strict_types=1);

/*
 * Reads the real database structure (columns, types, keys, constraints) from the Neon TEST branch,
 * which `php bin/db.php reset --test` builds from database/schema.sql, and writes it to tables.json
 * for the submission PDF. It also compares the columns with docs/data-model.md and prints differences.
 *
 * Usage: php docs/submission/schema-tables.php
 * Writes no connection details anywhere: only table and column information.
 */

use OndeVai\Core\Database;
use OndeVai\Core\Env;

require __DIR__ . '/../../vendor/autoload.php';

Env::load(__DIR__ . '/../../.env');

$db = Database::fromUrl((string) Env::get('TEST_DATABASE_URL'));

// The tables in the order of schema.sql
$tables = $db->query(
    "SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
      WHERE n.nspname = 'public' AND c.relkind = 'r' ORDER BY c.oid"
)->fetchAll(PDO::FETCH_COLUMN);

$columnsQuery = $db->prepare(
    "SELECT a.attname AS name, format_type(a.atttypid, a.atttypmod) AS type, a.attnotnull AS not_null,
            pg_get_expr(d.adbin, d.adrelid) AS default_value
       FROM pg_attribute a
       LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
      WHERE a.attrelid = :table::regclass AND a.attnum > 0 AND NOT a.attisdropped
      ORDER BY a.attnum"
);
$constraintsQuery = $db->prepare(
    "SELECT con.conname AS name, con.contype AS kind, pg_get_constraintdef(con.oid) AS definition,
            ARRAY(SELECT att.attname FROM unnest(con.conkey) k JOIN pg_attribute att
                   ON att.attrelid = con.conrelid AND att.attnum = k ORDER BY att.attnum) AS columns,
            con.confrelid::regclass::text AS ref_table
       FROM pg_constraint con
      WHERE con.conrelid = :table::regclass
      ORDER BY con.contype, con.conname"
);
// unique indexes that are not constraints (e.g. "at most one admin per group" with a WHERE)
$indexesQuery = $db->prepare(
    "SELECT i.relname AS name, pg_get_indexdef(i.oid) AS definition
       FROM pg_index x JOIN pg_class i ON i.oid = x.indexrelid
      WHERE x.indrelid = :table::regclass AND x.indisunique
        AND NOT EXISTS (SELECT 1 FROM pg_constraint c WHERE c.conindid = i.oid)"
);

$result = [];
foreach ($tables as $table) {
    $columnsQuery->execute(['table' => $table]);
    $columns = [];
    foreach ($columnsQuery->fetchAll() as $column) {
        $columns[$column['name']] = [
            'name' => $column['name'],
            'type' => $column['type'],
            'notNull' => (bool) $column['not_null'],
            'default' => $column['default_value'],
            'pk' => false,
            'fk' => null,
            'unique' => false,
            'checks' => [],
        ];
    }

    $constraintsQuery->execute(['table' => $table]);
    $tableConstraints = [];
    foreach ($constraintsQuery->fetchAll() as $constraint) {
        $cols = trim((string) $constraint['columns'], '{}');
        $cols = $cols === '' ? [] : explode(',', $cols);
        $single = count($cols) === 1 ? $cols[0] : null;
        switch ($constraint['kind']) {
            case 'p':
                foreach ($cols as $c) {
                    $columns[$c]['pk'] = true;
                }
                if (count($cols) > 1) {
                    $tableConstraints[] = 'PRIMARY KEY (' . implode(', ', $cols) . ')';
                }
                break;
            case 'f':
                preg_match('/REFERENCES (\w+)\(([^)]+)\)(.*)$/', $constraint['definition'], $m);
                if ($single !== null) {
                    $columns[$single]['fk'] = ['table' => $m[1] ?? $constraint['ref_table'], 'column' => $m[2] ?? '', 'extra' => trim($m[3] ?? '')];
                } else {
                    $tableConstraints[] = $constraint['definition'];
                }
                break;
            case 'u':
                if ($single !== null) {
                    $columns[$single]['unique'] = true;
                } else {
                    $tableConstraints[] = $constraint['definition'];
                }
                break;
            case 'c':
                // a check on one column belongs to that column, one over several columns to the table
                if ($single !== null) {
                    $columns[$single]['checks'][] = preg_replace('/^CHECK \((.*)\)$/s', '$1', $constraint['definition']);
                } else {
                    $tableConstraints[] = $constraint['definition'];
                }
                break;
        }
    }

    $indexesQuery->execute(['table' => $table]);
    foreach ($indexesQuery->fetchAll() as $index) {
        $tableConstraints[] = preg_replace('/^CREATE UNIQUE INDEX (\w+) ON public\.\w+ USING btree /', 'UNIQUE ', $index['definition']);
    }

    $result[] = ['name' => $table, 'columns' => array_values($columns), 'constraints' => $tableConstraints];
}

file_put_contents(__DIR__ . '/tables.json', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo 'tables.json: ' . count($result) . " tables\n";

// --- compare with docs/data-model.md: same tables and columns? ---
$doc = (string) file_get_contents(__DIR__ . '/../data-model.md');
$documented = [];
foreach (preg_split('/^### /m', $doc) as $section) {
    if (!preg_match('/^(\w+)\s*\n/', $section, $m)) {
        continue;
    }
    preg_match_all('/^\| ([a-z_]+) \| /m', $section, $rows); // column names are lowercase (skips other tables' headers)
    $documented[$m[1]] = array_values(array_diff($rows[1], ['Column']));
}

$differences = [];
foreach ($result as $table) {
    $name = $table['name'];
    $real = array_column($table['columns'], 'name');
    if (!isset($documented[$name])) {
        $differences[] = "table $name is not described in data-model.md";
        continue;
    }
    foreach (array_diff($real, $documented[$name]) as $c) {
        $differences[] = "$name.$c is in schema.sql but not in data-model.md";
    }
    foreach (array_diff($documented[$name], $real) as $c) {
        $differences[] = "$name.$c is in data-model.md but not in schema.sql";
    }
}
foreach (array_diff(array_keys($documented), array_column($result, 'name')) as $t) {
    if (preg_match('/^[a-z_]+$/', $t)) {
        $differences[] = "data-model.md describes $t, which is not a table in schema.sql";
    }
}
echo $differences === [] ? "data-model.md matches schema.sql (tables and columns)\n" : "Differences:\n  - " . implode("\n  - ", $differences) . "\n";
