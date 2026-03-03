/*!
 * ActionFilter.js — segment scope (Session / Action) integration for Matomo.
 *
 * What this file does:
 *  1. Loads the scope for every saved segment from ActionFilter.getScopes().
 *  2. Injects a "Apply to: Sessions | Actions" radio toggle into the segment
 *     editor form, pre-filled with the saved segment's current scope.
 *  3. Saves the chosen scope alongside segment create/update requests by
 *     appending &scope=... via $.ajaxPrefilter (same technique as SegmentCategories).
 *  4. Adds an "Action" badge next to action-scoped segments in the selector list.
 *  5. When an action-scoped segment is active, transparently routes the two most
 *     common action-level reports to the ActionFilter API:
 *       Actions.getPageUrls   → ActionFilter.getPageViews
 *       Actions.getPageTitles → ActionFilter.getPageTitles
 *     The segment parameter is renamed to actionFilter (same syntax).
 *
 * Architecture mirrors SegmentCategories.js to stay consistent.
 */
(function ($) {
    'use strict';

    // =========================================================
    //  State
    // =========================================================

    /** { idsegment (int) => 'session'|'action' } */
    var segmentScopes      = {};
    /** { idsegment (int) => definition (string) } */
    var segmentDefinitions = {};
    /** { definition (string) => 'session'|'action' } — quick reverse lookup */
    var definitionToScope  = {};

    /** Scope captured in $.ajaxPrefilter, consumed in ajaxComplete */
    var pendingScope       = null;
    /** Backup scope captured in click handler (fallback for new segments) */
    var pendingNewScope    = null;

    var enrichTimer            = null;
    var activeInjectionTimer   = null;
    var segmentListObserver    = null;
    var lastScopeLoad          = 0;

    // Reports that can be routed to ActionFilter when scope === 'action'.
    // key  = Matomo standard API method
    // value = ActionFilter replacement method
    var ACTION_LEVEL_ROUTING = {
        'Actions.getPageUrls':   'ActionFilter.getPageViews',
        'Actions.getPageTitles': 'ActionFilter.getPageTitles',
    };

    // =========================================================
    //  API helpers  (identical to SegmentCategories helpers)
    // =========================================================

    function apiGet(params, callback) {
        if (typeof ajaxHelper !== 'undefined') {
            var ajax = new ajaxHelper();
            ajax.addParams(params, 'GET');
            ajax.useCallbackInCaseOfError();
            ajax.setCallback(function (r) { callback(r); });
            ajax.send(false);
            return;
        }
        $.ajax({ url: 'index.php', method: 'GET', dataType: 'json', data: params })
            .done(function (r) { callback(r); })
            .fail(function ()  { callback({ result: 'error' }); });
    }

    // =========================================================
    //  Load scopes from server
    // =========================================================

    function loadScopes(callback) {
        apiGet({ module: 'API', format: 'json', method: 'ActionFilter.getScopes' }, function (response) {
            segmentScopes      = {};
            segmentDefinitions = {};
            definitionToScope  = {};

            var data = response;
            if (typeof data === 'string') {
                try { data = JSON.parse(data); } catch (e) { data = []; }
            }
            if (data && data.result === 'error') {
                if (window.console && console.warn) {
                    console.warn('ActionFilter.getScopes failed:', data.message || data);
                }
                lastScopeLoad = Date.now();
                if (callback) callback();
                return;
            }
            if (Array.isArray(data)) {
                data.forEach(function (row) {
                    if (!row || typeof row !== 'object') return;
                    var id    = parseInt(row.idsegment, 10);
                    var scope = (row.scope === 'action') ? 'action' : 'session';
                    var def   = (typeof row.definition === 'string') ? row.definition : '';
                    if (id) {
                        segmentScopes[id]      = scope;
                        segmentDefinitions[id] = def;
                        if (def) {
                            definitionToScope[def] = scope;
                        }
                    }
                });
            }
            lastScopeLoad = Date.now();
            if (callback) callback();
        });
    }

    // =========================================================
    //  Segment list enrichment — "Action" badge
    // =========================================================

    function enrichSegmentList() {
        var $ul = $('.segmentListContainer .segmentList > ul');
        if (!$ul.length) return;

        if (segmentListObserver) segmentListObserver.disconnect();

        // Remove previous badges
        $ul.find('.actionFilterScopeBadge').remove();

        $ul.find('li[data-idsegment]').each(function () {
            var id    = parseInt($(this).attr('data-idsegment'), 10);
            var scope = id ? (segmentScopes[id] || 'session') : 'session';
            if (scope === 'action') {
                $('<span class="actionFilterScopeBadge"></span>')
                    .text('Action')
                    .css({
                        background:    '#2563eb',
                        color:         '#fff',
                        fontSize:      '0.68em',
                        fontWeight:    '600',
                        padding:       '1px 5px',
                        borderRadius:  '3px',
                        marginLeft:    '5px',
                        verticalAlign: 'middle',
                        letterSpacing: '0.03em',
                        cursor:        'default',
                    })
                    .attr('title', 'Action-level segment — counts individual matching actions, not visits')
                    .insertAfter($(this).find('.segname'));
            }
        });

        reconnectSegmentListObserver();
    }

    function scheduleEnrich() {
        clearTimeout(enrichTimer);
        enrichTimer = setTimeout(function () {
            if (Date.now() - lastScopeLoad > 10000) {
                loadScopes(enrichSegmentList);
            } else {
                enrichSegmentList();
            }
        }, 150);
    }

    // =========================================================
    //  Form injection — scope radio toggle
    // =========================================================

    function injectScopeToggle($form, idSegment, scope) {
        if ($form.find('.actionFilterScopeRow').length) return; // already injected

        var isAction = (scope === 'action');
        var $row = $(
            '<div class="actionFilterScopeRow" style="' +
                'padding:8px 0 6px; margin-top:6px; border-top:1px solid #e8e8e8;' +
            '">' +
                '<input type="hidden" class="actionFilterScopeInput" value="' + (isAction ? 'action' : 'session') + '">' +
                '<span style="font-size:0.85em; font-weight:600; color:#555; display:block; margin-bottom:5px;">' +
                    'Apply to' +
                '</span>' +
                '<button type="button" class="actionFilterScopeBtn" data-scope="session" style="' +
                    'margin-right:6px; padding:3px 10px; font-size:0.85em; cursor:pointer; border-radius:3px; border:1px solid #bbb;' +
                    (!isAction ? 'background:#2563eb; color:#fff; border-color:#2563eb;' : 'background:#f5f5f5; color:#333;') +
                '">Sessions</button>' +
                '<button type="button" class="actionFilterScopeBtn" data-scope="action" style="' +
                    'padding:3px 10px; font-size:0.85em; cursor:pointer; border-radius:3px; border:1px solid #bbb;' +
                    (isAction ? 'background:#2563eb; color:#fff; border-color:#2563eb;' : 'background:#f5f5f5; color:#333;') +
                '">Actions</button>' +
                '<div class="actionFilterScopeHint" style="' +
                    'font-size:0.8em; color:#888; margin-top:4px; line-height:1.4;' +
                    (isAction ? '' : ' display:none;') +
                '">' +
                    'Action scope: counts only the specific matching page views &mdash; ' +
                    'not all pages in visits that contained those actions. ' +
                    'Best used with pageUrl / pageTitle dimensions.' +
                '</div>' +
            '</div>'
        );

        // Insert just below SegmentCategories row (or after the H3 if not present).
        var $anchor = $form.find('.segmentCategoryRow');
        if ($anchor.length) {
            $anchor.last().after($row);
        } else {
            $form.find('.segment-content > h3').after($row);
        }

        // Button click — update hidden input and re-style buttons.
        $row.find('.actionFilterScopeBtn').on('click.actionFilterScope', function () {
            var chosen = $(this).data('scope');
            $row.find('.actionFilterScopeInput').val(chosen);
            $row.find('.actionFilterScopeBtn').each(function () {
                var active = $(this).data('scope') === chosen;
                $(this).css({
                    background:   active ? '#2563eb' : '#f5f5f5',
                    color:        active ? '#fff'    : '#333',
                    borderColor:  active ? '#2563eb' : '#bbb',
                });
            });
            $row.find('.actionFilterScopeHint').toggle(chosen === 'action');
        });

        // Primary save path for EXISTING segments.
        $form.find('.saveAndApply').on('click.actionFilterScope', function () {
            var currentId = parseInt($form.find('.available_segments_select').val(), 10) || 0;
            var newScope  = $form.find('.actionFilterScopeInput').val() || 'session';
            var origScope = (currentId && segmentScopes[currentId]) ? segmentScopes[currentId] : 'session';

            if (currentId) {
                if (newScope !== origScope) {
                    segmentScopes[currentId] = newScope;
                    var def = segmentDefinitions[currentId];
                    if (def) definitionToScope[def] = newScope;
                }
            } else {
                pendingNewScope = newScope; // fallback for new segments
            }
        });
    }

    /**
     * Poll until .segment-element appears, then inject.
     * Mirrors SegmentCategories' waitForFormAndInject() exactly.
     */
    function waitForFormAndInject() {
        if (activeInjectionTimer) {
            clearInterval(activeInjectionTimer);
            activeInjectionTimer = null;
        }
        var tries = 0;
        activeInjectionTimer = setInterval(function () {
            var $form = $('.segment-element').first();
            if ($form.length) {
                clearInterval(activeInjectionTimer);
                activeInjectionTimer = null;
                var idSegment = parseInt($form.find('.available_segments_select').val(), 10) || 0;
                var scope     = idSegment ? (segmentScopes[idSegment] || 'session') : 'session';
                injectScopeToggle($form, idSegment, scope);
            } else if (++tries > 40) {
                clearInterval(activeInjectionTimer);
                activeInjectionTimer = null;
            }
        }, 50);
    }

    // =========================================================
    //  Detect form open
    // =========================================================

    $(document).on('click', '.segmentListContainer .editSegment', function () {
        waitForFormAndInject();
    });

    $(document).on('click', '.segmentListContainer .add_new_segment', function () {
        waitForFormAndInject();
    });

    // =========================================================
    //  Save — inject &scope= into SegmentEditor requests
    // =========================================================

    $.ajaxPrefilter(function (options) {
        if (!options.url) return;
        if (options.url.indexOf('method=SegmentEditor.add')    === -1 &&
            options.url.indexOf('method=SegmentEditor.update') === -1) return;

        var $input = $('.actionFilterScopeInput');
        if (!$input.length) return;

        var scope     = $input.val() || 'session';
        var $form     = $input.closest('.segment-element');
        var origScope = 'session';

        if ($form.length) {
            var segId = parseInt($form.find('.available_segments_select').val(), 10) || 0;
            if (segId && segmentScopes[segId]) origScope = segmentScopes[segId];
        }

        if (scope === origScope) return; // nothing changed

        pendingScope = scope;
        options.url += '&scope=' + encodeURIComponent(scope);
    });

    $(document).ajaxComplete(function (event, xhr, settings) {
        var url      = settings.url || '';
        var isAdd    = url.indexOf('method=SegmentEditor.add')    !== -1;
        var isUpdate = url.indexOf('method=SegmentEditor.update') !== -1;
        if (!isAdd && !isUpdate) return;

        var scope = null;
        if (pendingScope !== null)    { scope = pendingScope;    pendingScope    = null; }
        else if (pendingNewScope !== null) { scope = pendingNewScope; }
        pendingNewScope = null;

        if (scope !== null) {
            var response;
            try { response = JSON.parse(xhr.responseText); } catch (e) { response = null; }
            if (response && response.result !== 'error') {
                var idSegment;
                if (isAdd) {
                    idSegment = parseInt(response.value, 10);
                } else {
                    var m = url.match(/[?&]idSegment=(\d+)/i);
                    if (m) idSegment = parseInt(m[1], 10);
                }
                if (idSegment) {
                    segmentScopes[idSegment] = scope;
                    var def = segmentDefinitions[idSegment];
                    if (def) definitionToScope[def] = scope;
                }
            }
        }

        // Always reload scopes so definitionToScope stays current for routing.
        setTimeout(function () { loadScopes(enrichSegmentList); }, 400);
    });

    // =========================================================
    //  Report routing — action-scoped segments → ActionFilter API
    // =========================================================

    function getCurrentSegmentFromHash() {
        var hash = (window.location.hash || '').replace(/^#\??/, '');
        var parts = hash.split('&');
        for (var i = 0; i < parts.length; i++) {
            var eq = parts[i].indexOf('=');
            if (eq > 0 && parts[i].slice(0, eq) === 'segment') {
                try { return decodeURIComponent(parts[i].slice(eq + 1)); } catch (e) { return ''; }
            }
        }
        return '';
    }

    $.ajaxPrefilter(function (options) {
        if (!options.url) return;
        if (options.url.indexOf('method=SegmentEditor') !== -1) return; // skip saves

        // Find which action-level method is being called (if any).
        var matchedMethod     = null;
        var replacementMethod = null;
        for (var method in ACTION_LEVEL_ROUTING) {
            if (options.url.indexOf('method=' + method) !== -1) {
                matchedMethod     = method;
                replacementMethod = ACTION_LEVEL_ROUTING[method];
                break;
            }
        }
        if (!matchedMethod) return;

        // Determine the current segment.
        var segment = getCurrentSegmentFromHash();
        if (!segment) {
            // DataTable widgets also embed the segment directly in the request URL.
            var segMatch = options.url.match(/[?&]segment=([^&]*)/);
            if (segMatch) {
                try { segment = decodeURIComponent(segMatch[1]); } catch (e) { segment = ''; }
            }
        }
        if (!segment) return;

        var resolvedScope = definitionToScope[segment] || 'session';
        if (resolvedScope !== 'action') return;
        // Swap the method and rename segment → actionFilter (value stays identical).
        options.url = options.url
            .replace('method=' + matchedMethod, 'method=' + replacementMethod)
            .replace('&segment=', '&actionFilter=')
            .replace('?segment=', '?actionFilter=');
    });

    // =========================================================
    //  Observe segment list
    // =========================================================

    function reconnectSegmentListObserver() {
        var container = document.querySelector('.segmentListContainer');
        if (container && segmentListObserver) {
            segmentListObserver.observe(container, { childList: true, subtree: true });
        }
    }

    function observeSegmentList() {
        var container = document.querySelector('.segmentListContainer');
        if (!container) { setTimeout(observeSegmentList, 500); return; }
        segmentListObserver = new MutationObserver(scheduleEnrich);
        segmentListObserver.observe(container, { childList: true, subtree: true });
        enrichSegmentList();
    }

    // =========================================================
    //  Initialisation
    // =========================================================

    $(document).ready(function () {

        // Fallback MutationObserver for programmatic form opens.
        new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var nodes = mutations[i].addedNodes;
                for (var j = 0; j < nodes.length; j++) {
                    var n = nodes[j];
                    if (n.nodeType === 1 &&
                        n.classList &&
                        n.classList.contains('segment-element') &&
                        !$(n).find('.actionFilterScopeRow').length
                    ) {
                        (function (node) {
                            setTimeout(function () {
                                var $form     = $(node);
                                var idSegment = parseInt($form.find('.available_segments_select').val(), 10) || 0;
                                var scope     = idSegment ? (segmentScopes[idSegment] || 'session') : 'session';
                                injectScopeToggle($form, idSegment, scope);
                            }, 200);
                        }(n));
                    }
                }
            }
        }).observe(document.body, { childList: true, subtree: true });

        loadScopes(function () {
            enrichSegmentList();
            observeSegmentList();
        });

        window.addEventListener('pageshow', function (e) {
            if (e.persisted) loadScopes(enrichSegmentList);
        });
    });

}(jQuery));
