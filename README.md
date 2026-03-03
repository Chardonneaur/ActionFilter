# ActionFilter

Action-level filtering for Matomo. Addresses the limitation described in [matomo-org/matomo#22712](https://github.com/matomo-org/matomo/issues/22712) where segments only apply at the visit level. This plugin provides API methods that filter individual page views and actions directly, rather than filtering visits that contain matching actions.

> **Warning**
>
> This plugin is experimental and was coded using [Claude Code](https://claude.ai).
> It is provided without any warranty regarding quality, stability, or performance.
> This is a community project and is not officially supported by Matomo.

## Description

Matomo's built-in segment system works at the **visit level**: a segment like `pageUrl contains /products` returns all visits that contained at least one `/products` pageview, then counts *all* actions in those visits. This inflates metrics and makes it impossible to answer "how many times was `/products/*` viewed?" accurately.

ActionFilter solves this by adding:

- **API methods** (`ActionFilter.getPageViews`, `ActionFilter.getPageTitles`, `ActionFilter.getSummary`) that query `log_link_visit_action` directly, counting only the individual matching rows.
- **A Segment scope toggle** (Session / Action) in the Segment Editor. When a segment is marked as *Action* scope, the Pages and Page Titles reports automatically route to the ActionFilter API, giving you true action-level counts.
- **An Admin UI page** (Administration → Platform → Action Filter) for ad-hoc action-level filtering without creating a saved segment.

### Filter syntax

The action filter uses the same operator notation as Matomo segments:

| Example | Meaning |
|---|---|
| `pageUrl=@/products` | URL contains `/products` |
| `pageUrl==https://x.com/p` | URL exact match |
| `pageUrl!=https://x.com/p` | URL not equal |
| `pageUrl=^/blog` | URL starts with `/blog` |
| `pageTitle=@Home` | Page title contains `Home` |
| `pageUrl=@/prod;pageTitle!=Error` | AND condition (semicolon separator) |

**Supported dimensions:** `pageUrl`, `pageTitle`
**Supported operators:** `==` `!=` `=@` `!@` `=^`

## Requirements

- Matomo >= 5.0
- PHP >= 8.1

## Installation

### Manual Installation
1. Download or clone this repository into your `matomo/plugins/ActionFilter/` directory.
2. Activate the plugin in **Administration → System → Plugins**.

## License

GPL v3+. See [LICENSE](LICENSE) for details.
