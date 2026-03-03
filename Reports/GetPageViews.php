<?php
namespace Piwik\Plugins\ActionFilter\Reports;

use Piwik\Common;
use Piwik\Piwik;
use Piwik\Plugin\Report;
use Piwik\Plugin\ViewDataTable;

/**
 * Action-level page views report.
 *
 * Appears as a dashboard widget.  Unlike the standard Pages report (which counts
 * all pages in visits that contain matching actions), this report counts only the
 * individual actions that match the actionFilter parameter.
 *
 * Usage — set actionFilter in the URL when embedding the widget:
 *   pageUrl=@/products         (contains)
 *   pageUrl==https://x.com/p  (exact)
 *   pageUrl=^/blog             (starts with)
 *   pageTitle=@Home            (title contains)
 *   Multiple AND conditions:   pageUrl=@/products;pageTitle!=Error
 */
class GetPageViews extends Report
{
    protected function init(): void
    {
        parent::init();

        $this->name          = Piwik::translate('ActionFilter_ReportPageViews');
        $this->module        = 'ActionFilter';
        $this->action        = 'getPageViews';
        $this->categoryId    = 'Actions_Actions';
        $this->subcategoryId = 'ActionFilter_SubcategoryLabel';
        $this->order         = 60;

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
        // Forward the actionFilter URL param through to the API call.
        $actionFilter = Common::getRequestVar('actionFilter', '', 'string');
        if ($actionFilter !== '') {
            $view->requestConfig->request_parameters_to_modify['actionFilter'] = $actionFilter;
        }

        $view->config->columns_to_display = ['label', 'nb_hits', 'nb_visits', 'nb_uniq_visitors'];
        $view->config->addTranslations([
            'label'            => 'Actions_ColumnPageURL',
            'nb_hits'          => 'Actions_ColumnPageviews',
            'nb_visits'        => 'General_ColumnNbVisits',
            'nb_uniq_visitors' => 'General_ColumnNbUniqVisitors',
        ]);
        $view->requestConfig->filter_sort_column = 'nb_hits';
        $view->requestConfig->filter_sort_order  = 'desc';

        // Show the current filter so users know what's active.
        if ($actionFilter !== '') {
            $view->config->documentation = Piwik::translate('ActionFilter_ActiveFilter') . ': ' . htmlspecialchars($actionFilter);
        } else {
            $view->config->documentation = Piwik::translate('ActionFilter_NoFilterDoc');
        }
    }
}
