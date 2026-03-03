<?php
namespace Piwik\Plugins\ActionFilter\Reports;

use Piwik\Common;
use Piwik\Piwik;
use Piwik\Plugin\Report;
use Piwik\Plugin\ViewDataTable;

/**
 * Action-level page titles report.  Same concept as GetPageViews but groups by title.
 */
class GetPageTitles extends Report
{
    protected function init(): void
    {
        parent::init();

        $this->name          = Piwik::translate('ActionFilter_ReportPageTitles');
        $this->module        = 'ActionFilter';
        $this->action        = 'getPageTitles';
        $this->categoryId    = 'Actions_Actions';
        $this->subcategoryId = 'ActionFilter_SubcategoryLabel';
        $this->order         = 61;

        $this->metrics = [
            'nb_hits',
            'nb_visits',
            'nb_uniq_visitors',
        ];

        $this->hasGoalMetrics    = false;
        $this->isSubtableReport  = false;
    }

    public function configureView(ViewDataTable $view): void
    {
        $actionFilter = Common::getRequestVar('actionFilter', '', 'string');
        if ($actionFilter !== '') {
            $view->requestConfig->request_parameters_to_modify['actionFilter'] = $actionFilter;
        }

        $view->config->columns_to_display = ['label', 'nb_hits', 'nb_visits', 'nb_uniq_visitors'];
        $view->config->addTranslations([
            'label'            => 'Actions_ColumnPageName',
            'nb_hits'          => 'Actions_ColumnPageviews',
            'nb_visits'        => 'General_ColumnNbVisits',
            'nb_uniq_visitors' => 'General_ColumnNbUniqVisitors',
        ]);
        $view->requestConfig->filter_sort_column = 'nb_hits';
        $view->requestConfig->filter_sort_order  = 'desc';

        if ($actionFilter !== '') {
            $view->config->documentation = Piwik::translate('ActionFilter_ActiveFilter') . ': ' . htmlspecialchars($actionFilter);
        } else {
            $view->config->documentation = Piwik::translate('ActionFilter_NoFilterDoc');
        }
    }
}
