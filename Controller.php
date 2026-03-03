<?php
namespace Piwik\Plugins\ActionFilter;

use Piwik\Common;
use Piwik\Piwik;
use Piwik\Plugin\ControllerAdmin;

/**
 * Dedicated UI page for action-level filtering.
 * Accessible at Administration → Platform → Action Filter (superuser only).
 *
 * Uses GET so the filtered URL is bookmarkable / shareable.
 */
class Controller extends ControllerAdmin
{
    public function index(): string
    {
        Piwik::checkUserHasSuperUserAccess();

        $idSite       = Common::getRequestVar('idSite', 1, 'int');
        $period       = Common::getRequestVar('period', 'day', 'string');
        $date         = Common::getRequestVar('date', 'yesterday', 'string');
        $actionFilter = Common::getRequestVar('actionFilter', '', 'string');
        $filterType   = Common::getRequestVar('filterType', 'pageViews', 'string');
        $filterLimit  = Common::getRequestVar('filterLimit', 100, 'int');

        $results = null;
        $summary = null;
        $error   = null;

        if ($actionFilter !== '') {
            try {
                $api = API::getInstance();

                if ($filterType === 'pageTitles') {
                    $dataTable = $api->getPageTitles($idSite, $period, $date, $actionFilter, $filterLimit);
                } else {
                    $dataTable = $api->getPageViews($idSite, $period, $date, $actionFilter, $filterLimit);
                }

                $summaryTable = $api->getSummary($idSite, $period, $date, $actionFilter);

                $results = [];
                foreach ($dataTable->getRows() as $row) {
                    $results[] = $row->getColumns();
                }

                $summaryRows = $summaryTable->getRows();
                if (!empty($summaryRows)) {
                    $summary = $summaryRows[0]->getColumns();
                }
            } catch (\Exception $e) {
                $error = $e->getMessage();
            }
        }

        return $this->renderTemplate('index', [
            'idSite'       => $idSite,
            'period'       => $period,
            'date'         => $date,
            'actionFilter' => $actionFilter,
            'filterType'   => $filterType,
            'filterLimit'  => $filterLimit,
            'results'      => $results,
            'summary'      => $summary,
            'error'        => $error,
        ]);
    }
}
