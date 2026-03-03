<?php
namespace Piwik\Plugins\ActionFilter;

use Piwik\Common;
use Piwik\Db;

/**
 * Database access for segment scope storage.
 * Static methods mirror the SegmentCategories\Model pattern.
 */
class Model
{
    private static function getTable(): string
    {
        return Common::prefixTable('segment_scope');
    }

    public static function install(): void
    {
        $table = self::getTable();
        Db::exec("CREATE TABLE IF NOT EXISTS `{$table}` (
            `idsegment` INT UNSIGNED NOT NULL,
            `scope`     VARCHAR(10)  NOT NULL DEFAULT 'session',
            PRIMARY KEY (`idsegment`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    }

    public static function uninstall(): void
    {
        Db::dropTables([self::getTable()]);
    }

    /**
     * Persist the scope for a segment.
     * 'session' is the default: stored rows are only kept for 'action' scope.
     */
    public static function setScope(int $idsegment, string $scope): void
    {
        $table = self::getTable();

        if ($scope !== 'action') {
            // Remove the row — absence means session scope (default).
            Db::query("DELETE FROM `{$table}` WHERE idsegment = ?", [$idsegment]);
        } else {
            Db::query(
                "INSERT INTO `{$table}` (idsegment, scope) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE scope = VALUES(scope)",
                [$idsegment, $scope]
            );
        }
    }

    public static function deleteScope(int $idsegment): void
    {
        Db::query("DELETE FROM `" . self::getTable() . "` WHERE idsegment = ?", [$idsegment]);
    }

    /**
     * Returns all rows from the table (action-scoped segments only).
     * @return array<array{idsegment:int, scope:string}>
     */
    public static function getAllScopes(): array
    {
        return Db::fetchAll("SELECT idsegment, scope FROM `" . self::getTable() . "`");
    }

    /**
     * Returns 'action' if the given segment definition is stored as action-scoped,
     * 'session' otherwise (including when the segment is unknown).
     */
    public static function getScopeByDefinition(string $definition): string
    {
        if ($definition === '') {
            return 'session';
        }

        $table    = self::getTable();
        $segTable = Common::prefixTable('segment');

        $row = Db::fetchRow(
            "SELECT ss.scope
             FROM `{$table}` ss
             INNER JOIN `{$segTable}` s ON s.idsegment = ss.idsegment
             WHERE s.definition = ?
             LIMIT 1",
            [$definition]
        );

        return ($row && ($row['scope'] ?? '') === 'action') ? 'action' : 'session';
    }
}
