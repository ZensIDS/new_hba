<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Pembantu migrasi Tahap B (todolist_qty_desimal.md): mengubah kolom qty INTEGER menjadi
 * DECIMAL(12,3) tanpa kehilangan NULL/DEFAULT, termasuk kolom generated yang bergantung padanya.
 *
 * MySQL/MariaDB memakai ALTER TABLE ... MODIFY (tidak butuh doctrine/dbal). SQLite dilewati
 * (SQLite menyimpan angka desimal di kolom integer tanpa masalah). Driver lain ditolak.
 */
class QtyColumnMigrator
{
    /** Definisi satu kolom qty. */
    public static function col(
        string $table,
        string $column,
        string $int = 'INT',
        bool $nullable = false,
        ?string $default = null,
        int $precision = 12
    ): array {
        return compact('table', 'column', 'int', 'nullable', 'default', 'precision');
    }

    /** Definisi satu kolom generated (STORED) yang bergantung pada kolom qty lain. */
    public static function generated(string $table, string $column, string $expression, int $precision = 12): array
    {
        return compact('table', 'column', 'expression', 'precision');
    }

    /** INTEGER -> DECIMAL(p,3). */
    public static function up(array $columns, array $generated = []): void
    {
        if (! self::shouldRun()) {
            return;
        }

        self::dropGenerated($generated);

        foreach ($columns as $c) {
            if (! Schema::hasColumn($c['table'], $c['column'])) {
                continue;
            }

            DB::statement(sprintf(
                'ALTER TABLE `%s` MODIFY `%s` DECIMAL(%d,3) %s%s',
                $c['table'],
                $c['column'],
                $c['precision'],
                $c['nullable'] ? 'NULL' : 'NOT NULL',
                $c['default'] !== null ? ' DEFAULT '.$c['default'] : ''
            ));
        }

        foreach ($generated as $g) {
            if (! Schema::hasTable($g['table'])) {
                continue;
            }

            DB::statement(sprintf(
                'ALTER TABLE `%s` ADD COLUMN `%s` DECIMAL(%d,3) GENERATED ALWAYS AS (%s) STORED',
                $g['table'],
                $g['column'],
                $g['precision'],
                $g['expression']
            ));
        }
    }

    /** DECIMAL -> INTEGER lagi (pecahan akan dibulatkan; hanya untuk rollback darurat). */
    public static function down(array $columns, array $generated = []): void
    {
        if (! self::shouldRun()) {
            return;
        }

        self::dropGenerated($generated);

        foreach ($columns as $c) {
            if (! Schema::hasColumn($c['table'], $c['column'])) {
                continue;
            }

            DB::statement(sprintf(
                'ALTER TABLE `%s` MODIFY `%s` %s %s%s',
                $c['table'],
                $c['column'],
                $c['int'],
                $c['nullable'] ? 'NULL' : 'NOT NULL',
                $c['default'] !== null ? ' DEFAULT '.$c['default'] : ''
            ));
        }

        foreach ($generated as $g) {
            if (! Schema::hasTable($g['table'])) {
                continue;
            }

            DB::statement(sprintf(
                'ALTER TABLE `%s` ADD COLUMN `%s` INT GENERATED ALWAYS AS (%s) STORED',
                $g['table'],
                $g['column'],
                $g['expression']
            ));
        }
    }

    private static function dropGenerated(array $generated): void
    {
        foreach ($generated as $g) {
            if (Schema::hasColumn($g['table'], $g['column'])) {
                DB::statement(sprintf('ALTER TABLE `%s` DROP COLUMN `%s`', $g['table'], $g['column']));
            }
        }
    }

    private static function shouldRun(): bool
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return true;
        }

        if ($driver === 'sqlite') {
            return false;
        }

        throw new RuntimeException("Migrasi qty desimal belum mendukung driver database '{$driver}'.");
    }
}