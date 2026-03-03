<?php
/**
 * ActionFilter API — action-level filtered reports.
 *
 * Unlike Matomo's standard segment system (which filters *visits* containing matching
 * actions), these methods filter individual actions and aggregate only the matching
 * rows from log_link_visit_action.
 *
 * ## Filter syntax
 *
 * The `$actionFilter` parameter uses the same operator notation as Matomo segments:
 *
 *   pageUrl=@/products          URL contains "/products"
 *   pageUrl==https://x.com/y   URL is exactly "https://x.com/y"
 *   pageUrl!=https://x.com/y   URL is not "https://x.com/y"
 *   pageUrl=^/blog              URL starts with "/blog"
 *   pageTitle=@Home             Page title contains "Home"
 *   pageTitle!=404              Page title is not "404"
 *
 * Multiple conditions are ANDed with a semicolon:
 *   pageUrl=@/products;pageTitle!=Error
 *
 * Supported dimensions: pageUrl, pageTitle
 * Supported operators:  == != =@ !@ =^
 *
 * ## Example API call
 *
 *   ?module=API&method=ActionFilter.getPageViews
 *     &idSite=1&period=day&date=today
 *     &actionFilter=pageUrl=@/products
 */
namespace Piwik\Plugins\ActionFilter;

use Piwik\Common;
use Piwik\DataTable;
use Piwik\Db;
use Piwik\Period\Factory as PeriodFactory;
use Piwik\Piwik;
use Piwik\Plugins\SegmentEditor\API as SegmentEditorAPI;
use Piwik\Site;

class API extends \Piwik\Plugin\API
{
    // URL prefix codes stored in log_action.url_prefix
    private const URL_PREFIXES = [
        0 => 'http://',
        1 => 'http://www.',
        2 => 'https://',
        3 => 'https://www.',
    ];

    /**
     * Get page views filtered at the action level.
     *
     * Returns one row per unique page URL, with counts reflecting only the
     * matching page views (not all page views in matching visits).
     *
     * @param int    $idSite        Site ID.
     * @param string $period        Period type: day, week, month, year, range.
     * @param string $date          Date string (e.g. "today", "2024-01-15", "last7").
     * @param string $actionFilter  Action-level filter expression (see class doc).
     * @param int    $filterLimit   Max rows returned (default 100, max 5000).
     * @return DataTable  Columns: label, nb_hits, nb_visits, nb_uniq_visitors.
     */
    public function getPageViews(
        int $idSite,
        string $period,
        string $date,
        string $actionFilter = '',
        int $filterLimit = 100
    ): DataTable {
        Piwik::checkUserHasViewAccess($idSite);

        $filterLimit = min(max(1, $filterLimit), 5000);
        [$startDate, $endDate] = $this->getDateRange($idSite, $period, $date);
        $filter = $this->parseActionFilter($actionFilter);

        $llvaTable = Common::prefixTable('log_link_visit_action');
        $laTable   = Common::prefixTable('log_action');

        // Always JOIN for URL (INNER JOIN so only page-view rows are returned).
        // Conditionally LEFT JOIN for title when the filter references it.
        $joins = "JOIN `{$laTable}` AS la_url
                      ON llva.idaction_url = la_url.idaction
                     AND la_url.type = 1";   // type 1 = page URL

        if ($filter['needsTitleJoin']) {
            $joins .= "\nLEFT JOIN `{$laTable}` AS la_title
                           ON llva.idaction_name = la_title.idaction";
        }

        $where = "llva.idsite = ? AND llva.server_time >= ? AND llva.server_time < ?";
        $bind  = [$idSite, $startDate, $endDate];

        if (!empty($filter['sql'])) {
            $where .= " AND ({$filter['sql']})";
            $bind   = array_merge($bind, $filter['bind']);
        }

        $sql = "SELECT
                    la_url.name       AS raw_label,
                    la_url.url_prefix AS url_prefix,
                    COUNT(*)                           AS nb_hits,
                    COUNT(DISTINCT llva.idvisit)       AS nb_visits,
                    COUNT(DISTINCT llva.idvisitor)     AS nb_uniq_visitors
                FROM `{$llvaTable}` AS llva
                {$joins}
                WHERE {$where}
                GROUP BY la_url.idaction
                ORDER BY nb_hits DESC
                LIMIT " . (int)$filterLimit;

        $rows = Db::fetchAll($sql, $bind);

        return $this->buildDataTable($rows, true);
    }

    /**
     * Get page titles filtered at the action level.
     *
     * Returns one row per unique page title, with counts reflecting only the
     * matching page views (not all page views in matching visits).
     *
     * @param int    $idSite        Site ID.
     * @param string $period        Period type: day, week, month, year, range.
     * @param string $date          Date string.
     * @param string $actionFilter  Action-level filter expression (see class doc).
     *                              Supported dimensions: pageUrl, pageTitle.
     * @param int    $filterLimit   Max rows returned (default 100, max 5000).
     * @return DataTable  Columns: label, nb_hits, nb_visits, nb_uniq_visitors.
     */
    public function getPageTitles(
        int $idSite,
        string $period,
        string $date,
        string $actionFilter = '',
        int $filterLimit = 100
    ): DataTable {
        Piwik::checkUserHasViewAccess($idSite);

        $filterLimit = min(max(1, $filterLimit), 5000);
        [$startDate, $endDate] = $this->getDateRange($idSite, $period, $date);
        $filter = $this->parseActionFilter($actionFilter);

        $llvaTable = Common::prefixTable('log_link_visit_action');
        $laTable   = Common::prefixTable('log_action');

        // Both URL and title joins are always needed here.
        $joins = "JOIN `{$laTable}` AS la_url
                      ON llva.idaction_url = la_url.idaction
                     AND la_url.type = 1
                 JOIN `{$laTable}` AS la_title
                      ON llva.idaction_name = la_title.idaction";

        $where = "llva.idsite = ? AND llva.server_time >= ? AND llva.server_time < ?";
        $bind  = [$idSite, $startDate, $endDate];

        if (!empty($filter['sql'])) {
            $where .= " AND ({$filter['sql']})";
            $bind   = array_merge($bind, $filter['bind']);
        }

        $sql = "SELECT
                    la_title.name                      AS raw_label,
                    COUNT(*)                           AS nb_hits,
                    COUNT(DISTINCT llva.idvisit)       AS nb_visits,
                    COUNT(DISTINCT llva.idvisitor)     AS nb_uniq_visitors
                FROM `{$llvaTable}` AS llva
                {$joins}
                WHERE {$where}
                GROUP BY la_title.idaction
                ORDER BY nb_hits DESC
                LIMIT " . (int)$filterLimit;

        $rows = Db::fetchAll($sql, $bind);

        return $this->buildDataTable($rows, false);
    }

    /**
     * Get summary stats for action-level filtered data.
     *
     * Returns a single-row DataTable with totals for the matching actions.
     *
     * @param int    $idSite        Site ID.
     * @param string $period        Period type.
     * @param string $date          Date string.
     * @param string $actionFilter  Action-level filter expression.
     * @return DataTable  Columns: nb_hits, nb_visits, nb_uniq_visitors, nb_uniq_pages.
     */
    public function getSummary(
        int $idSite,
        string $period,
        string $date,
        string $actionFilter = ''
    ): DataTable {
        Piwik::checkUserHasViewAccess($idSite);

        [$startDate, $endDate] = $this->getDateRange($idSite, $period, $date);
        $filter = $this->parseActionFilter($actionFilter);

        $llvaTable = Common::prefixTable('log_link_visit_action');
        $laTable   = Common::prefixTable('log_action');

        $joins = "JOIN `{$laTable}` AS la_url
                      ON llva.idaction_url = la_url.idaction
                     AND la_url.type = 1";

        if ($filter['needsTitleJoin']) {
            $joins .= "\nLEFT JOIN `{$laTable}` AS la_title
                           ON llva.idaction_name = la_title.idaction";
        }

        $where = "llva.idsite = ? AND llva.server_time >= ? AND llva.server_time < ?";
        $bind  = [$idSite, $startDate, $endDate];

        if (!empty($filter['sql'])) {
            $where .= " AND ({$filter['sql']})";
            $bind   = array_merge($bind, $filter['bind']);
        }

        $sql = "SELECT
                    COUNT(*)                           AS nb_hits,
                    COUNT(DISTINCT llva.idvisit)       AS nb_visits,
                    COUNT(DISTINCT llva.idvisitor)     AS nb_uniq_visitors,
                    COUNT(DISTINCT la_url.idaction)    AS nb_uniq_pages
                FROM `{$llvaTable}` AS llva
                {$joins}
                WHERE {$where}";

        $row = Db::fetchRow($sql, $bind);

        $dataTable = new DataTable();
        $dataTable->addRowFromSimpleArray([
            'nb_hits'          => (int)($row['nb_hits'] ?? 0),
            'nb_visits'        => (int)($row['nb_visits'] ?? 0),
            'nb_uniq_visitors' => (int)($row['nb_uniq_visitors'] ?? 0),
            'nb_uniq_pages'    => (int)($row['nb_uniq_pages'] ?? 0),
        ]);

        return $dataTable;
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Parse an action filter string into a SQL fragment + bind params.
     *
     * @param  string $filter  e.g. "pageUrl=@/products;pageTitle!=Error"
     * @return array{sql: string, bind: array, needsTitleJoin: bool}
     */
    private function parseActionFilter(string $filter): array
    {
        if (trim($filter) === '') {
            return ['sql' => '', 'bind' => [], 'needsTitleJoin' => false];
        }

        $conditions    = [];
        $bind          = [];
        $needsTitleJoin = false;

        // Semicolons split AND conditions; allow \; as a literal semicolon.
        $parts = preg_split('/(?<!\\\\);/', $filter);

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            // Dimension + operator + value.
            // Operators ordered longest-first so =@ is matched before =.
            if (!preg_match(
                '/^(pageUrl|pageTitle)(==|!=|=@|!@|=\^)(.+)$/s',
                $part,
                $m
            )) {
                continue; // Silently skip unrecognised parts.
            }

            [, $dim, $op, $val] = $m;
            $val = str_replace('\\;', ';', $val); // Unescape literal semicolons.

            if ($dim === 'pageTitle') {
                $needsTitleJoin = true;
                $col = 'la_title.name';
            } else {
                $col = 'la_url.name';
            }

            switch ($op) {
                case '==':
                    $conditions[] = "{$col} = ?";
                    $bind[]       = $val;
                    break;

                case '!=':
                    $conditions[] = "{$col} != ?";
                    $bind[]       = $val;
                    break;

                case '=@':
                    $conditions[] = "{$col} LIKE ?";
                    $bind[]       = '%' . $this->escapeLike($val) . '%';
                    break;

                case '!@':
                    $conditions[] = "{$col} NOT LIKE ?";
                    $bind[]       = '%' . $this->escapeLike($val) . '%';
                    break;

                case '=^':
                    $conditions[] = "{$col} LIKE ?";
                    $bind[]       = $this->escapeLike($val) . '%';
                    break;
            }
        }

        return [
            'sql'           => implode(' AND ', $conditions),
            'bind'          => $bind,
            'needsTitleJoin' => $needsTitleJoin,
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Compute UTC start/end datetime strings for a period + site timezone.
     *
     * log_link_visit_action.server_time is stored in UTC, so we convert the
     * period's local dates to UTC before building the WHERE clause.
     *
     * @return array{string, string}  [startDatetime, endDatetime] (exclusive end)
     */
    private function getDateRange(int $idSite, string $period, string $date): array
    {
        $timezone  = Site::getTimezoneFor($idSite);
        $periodObj = PeriodFactory::makePeriodFromQueryParams($timezone, $period, $date);

        // getDateStart / getDateEnd return a Date representing local midnight.
        $startLocal = $periodObj->getDateStart()->toString('Y-m-d');
        $endLocal   = $periodObj->getDateEnd()->toString('Y-m-d');

        // Convert local midnight → UTC via PHP's DateTimeZone.
        $tz  = new \DateTimeZone($timezone);
        $utc = new \DateTimeZone('UTC');

        $startDt = new \DateTime("{$startLocal} 00:00:00", $tz);
        $endDt   = new \DateTime("{$endLocal} 23:59:59", $tz);
        $endDt->modify('+1 second'); // Make the end bound exclusive.

        $startDt->setTimezone($utc);
        $endDt->setTimezone($utc);

        return [
            $startDt->format('Y-m-d H:i:s'),
            $endDt->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Build a DataTable from raw DB rows.
     *
     * @param array $rows       Rows from Db::fetchAll().
     * @param bool  $hasUrlPrefix  Whether rows contain url_prefix for URL reconstruction.
     * @return DataTable
     */
    private function buildDataTable(array $rows, bool $hasUrlPrefix): DataTable
    {
        $dataTable = new DataTable();

        foreach ($rows as $row) {
            $label = $row['raw_label'];

            if ($hasUrlPrefix && isset($row['url_prefix'])) {
                $prefix = self::URL_PREFIXES[(int)$row['url_prefix']] ?? '';
                $label  = $prefix . $label;
            }

            $dataTable->addRowFromSimpleArray([
                'label'            => $label,
                'nb_hits'          => (int)$row['nb_hits'],
                'nb_visits'        => (int)$row['nb_visits'],
                'nb_uniq_visitors' => (int)$row['nb_uniq_visitors'],
            ]);
        }

        return $dataTable;
    }

    // -------------------------------------------------------------------------
    // Segment scope management
    // -------------------------------------------------------------------------

    /**
     * Returns scope metadata for all segments accessible to the current user.
     *
     * Used by the frontend to know which saved segments are action-scoped so it
     * can route their reports to the ActionFilter API instead of the standard archive.
     *
     * Returns a sequential array of objects (avoids Matomo JSON wrapping):
     *   [{"idsegment": 14, "definition": "pageUrl=@/products", "scope": "action"}, ...]
     *
     * Segments not in the scope table default to "session".
     */
    public function getScopes(): array
    {
        Piwik::checkUserIsNotAnonymous();

        $accessible = SegmentEditorAPI::getInstance()->getAll();
        if (!is_array($accessible) || empty($accessible)) {
            return [];
        }

        // Build a lookup: idsegment → scope (only stored rows, which are 'action')
        $allScopes = Model::getAllScopes();
        $scopeMap  = [];
        foreach ($allScopes as $row) {
            $scopeMap[(int) $row['idsegment']] = $row['scope'];
        }

        $result = [];
        foreach ($accessible as $seg) {
            $id     = (int) $seg['idsegment'];
            $result[] = [
                'idsegment'  => $id,
                'definition' => $seg['definition'] ?? '',
                'scope'      => $scopeMap[$id] ?? 'session',
            ];
        }

        return $result;
    }

    /**
     * Set the scope for a saved segment.
     *
     * @param int    $idSegment
     * @param string $scope  'session' (default) or 'action'
     */
    public function setScope(int $idSegment, string $scope = 'session'): bool
    {
        Piwik::checkUserIsNotAnonymous();

        if (!in_array($scope, ['session', 'action'], true)) {
            throw new \InvalidArgumentException("Invalid scope '{$scope}'. Use 'session' or 'action'.");
        }

        // Verify the user has access to this segment (throws on failure).
        SegmentEditorAPI::getInstance()->get($idSegment);

        Model::setScope($idSegment, $scope);

        return true;
    }
}
