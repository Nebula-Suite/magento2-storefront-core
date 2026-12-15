# Nebula Storefront Core
![Nebula Theme](https://img.shields.io/badge/Nebula-Theme-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45) ![Included in Pro](https://img.shields.io/badge/Also%20in-Pro-B4560F)

Nebula Storefront core module: view models, blocks, controllers, DI, CSP collectors, JSON-layout composer, and configuration for the Nebula Storefront frontend theme.

Part of the Nebula Storefront theme stack.

## Install

Consumed via a Composer path repository as part of the Nebula Storefront theme stack; it is not
installed standalone from a public registry.

## 404 pages

Every 404 is served with `noindex,follow`. The page content comes from the CMS no-route
page (`web/default/cms_no_route`). Free has no CMS translation, so make one page per
language and assign each store view its own page at Store View scope.

## Back/forward cache

On a Nebula Storefront shop, pages the full page cache may store (home, category, product, CMS) are sent without
`no-store`, so the browser can restore them instantly on Back and Forward. Cart, checkout and account pages keep
`no-store`. The theme refreshes the cart, account and form key on a restore. Switch: Stores, Configuration,
Nebula, Nebula Storefront, Performance, Back/Forward Cache (default Yes).

The header rule comes from Magento's own fix, [magento/magento2#40750](https://github.com/magento/magento2/pull/40750),
packaged by GrimLink as [magento-patch-bfcache](https://github.com/GrimLink/magento-patch-bfcache). Thanks to both.
Once a Magento release carries the fix, the plugin finds nothing to change and stays idle.

## Docs

- Developer docs: [`docs/developer/`](../../docs/developer/index.md)

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Siteation. See [LICENSE](LICENSE).

## Source

> Read-only mirror of [frontend/src/magento2-storefront-core](https://github.com/Nebula-Suite/frontend/tree/main/src/magento2-storefront-core). Open issues and pull requests there.
