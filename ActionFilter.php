<?php
/**
 * ActionFilter plugin for Matomo.
 *
 * Addresses https://github.com/matomo-org/matomo/issues/22712
 *
 * The problem: Matomo's segment system works at the *visit* level — a segment like
 * "pageUrl contains /products" returns all visits that contained at least one /products
 * pageview, then counts *all* actions in those visits. This inflates metrics and makes
 * it impossible to answer "how many times was /products/* viewed?" accurately via the
 * segment system alone.
 *
 * This plugin extends the Segment Editor with a "Scope" toggle (Session / Action).
 * When a segment is marked as Action scope, reports that support action-level queries
 * (Pages, Page Titles) automatically route to the ActionFilter API instead of the
 * standard archive, counting only the individual matching actions.
 */
namespace Piwik\Plugins\ActionFilter;

use Piwik\Common;

class ActionFilter extends \Piwik\Plugin
{
    public function install(): void
    {
        Model::install();
    }

    public function uninstall(): void
    {
        Model::uninstall();
    }

    public function registerEvents(): array
    {
        return [
            // Save scope alongside segment updates/creates.
            'SegmentEditor.update'             => 'onSegmentSaved',
            'API.SegmentEditor.add.end'        => 'onSegmentAdded',
            // Clean up when a segment is deleted.
            'SegmentEditor.deactivate'         => 'onSegmentDeactivate',
            // Transparently route action-scoped segments to action-level queries.
            'API.Actions.getPageUrls.end'      => 'onActionsGetPageUrlsEnd',
            'API.Actions.getPageTitles.end'    => 'onActionsGetPageTitlesEnd',
            // Register the JS file.
            'AssetManager.getJavaScriptFiles'  => 'getJsFiles',
            // Report the table so Matomo knows about it.
            'Db.getTablesInstalled'            => 'getTablesInstalled',
        ];
    }

    /**
     * Fires when SegmentEditor.update() is called.
     * If the HTTP request contains a `scope` param (injected by the JS via
     * $.ajaxPrefilter), persist it alongside the segment.
     */
    public function onSegmentSaved($idSegment): void
    {
        if (!isset($_GET['scope']) && !isset($_POST['scope'])) {
            return;
        }
        $scope = Common::getRequestVar('scope', 'session', 'string');
        if (in_array($scope, ['session', 'action'], true)) {
            Model::setScope((int) $idSegment, $scope);
        }
    }

    /**
     * Fires after SegmentEditor.add() completes (via API.SegmentEditor.add.end hook).
     * $returnedValue is the new idsegment returned by SegmentEditor.add.
     */
    public function onSegmentAdded(&$returnedValue, array $info): void
    {
        if (!isset($_GET['scope']) && !isset($_POST['scope'])) {
            return;
        }
        $idsegment = (int) $returnedValue;
        if (!$idsegment) {
            return;
        }
        $scope = Common::getRequestVar('scope', 'session', 'string');
        if (in_array($scope, ['session', 'action'], true)) {
            Model::setScope($idsegment, $scope);
        }
    }

    /** Remove scope when a segment is deleted. */
    public function onSegmentDeactivate($idSegment): void
    {
        Model::deleteScope((int) $idSegment);
    }

    /**
     * If the active segment is action-scoped, replace the Actions.getPageUrls
     * result with action-level page-view counts from ActionFilter.getPageViews.
     */
    public function onActionsGetPageUrlsEnd(&$returnedValue, array $info): void
    {
        $segment = rawurldecode(Common::getRequestVar('segment', '', 'string'));
        if ($segment === '') return;
        if (Model::getScopeByDefinition($segment) !== 'action') return;

        $idSite = Common::getRequestVar('idSite', 0, 'int');
        $period = Common::getRequestVar('period', '', 'string');
        $date   = Common::getRequestVar('date', '', 'string');
        if (!$idSite || $period === '' || $date === '') return;

        $returnedValue = API::getInstance()->getPageViews($idSite, $period, $date, $segment);
    }

    /**
     * If the active segment is action-scoped, replace the Actions.getPageTitles
     * result with action-level page-title counts from ActionFilter.getPageTitles.
     */
    public function onActionsGetPageTitlesEnd(&$returnedValue, array $info): void
    {
        $segment = rawurldecode(Common::getRequestVar('segment', '', 'string'));
        if ($segment === '') return;
        if (Model::getScopeByDefinition($segment) !== 'action') return;

        $idSite = Common::getRequestVar('idSite', 0, 'int');
        $period = Common::getRequestVar('period', '', 'string');
        $date   = Common::getRequestVar('date', '', 'string');
        if (!$idSite || $period === '' || $date === '') return;

        $returnedValue = API::getInstance()->getPageTitles($idSite, $period, $date, $segment);
    }

    public function getJsFiles(array &$jsFiles): void
    {
        $jsFiles[] = 'plugins/ActionFilter/ActionFilter.js';
    }

    public function getTablesInstalled(array &$tables): void
    {
        $tables[] = Common::prefixTable('segment_scope');
    }
}
