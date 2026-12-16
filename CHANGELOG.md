# Changelog

## [1.13.0](https://github.com/byte8io/magento-horizon/compare/v1.12.2...v1.13.0) (2026-12-16)


### Features

* choose which products search returns by their visibility ([9225b8a](https://github.com/byte8io/magento-horizon/commit/9225b8a7f3fe5de2f3c113a5aef359072107bc31))

## [1.12.2](https://github.com/byte8io/magento-horizon/compare/v1.12.1...v1.12.2) (2026-12-14)


### Bug Fixes

* a full reindex no longer fails with "Duplicate entry" or empties the index ([18b2e6a](https://github.com/byte8io/magento-horizon/commit/18b2e6ac5d05d121d8df5935928b34fadf654007))

## [1.12.1](https://github.com/byte8io/magento-horizon/compare/v1.12.0...v1.12.1) (2026-12-14)


### Bug Fixes

* stock answers match what the storefront sells ([4fac7f9](https://github.com/byte8io/magento-horizon/commit/4fac7f9e646caede49ad42cab81813e9d34e1b62))

## [1.12.0](https://github.com/byte8io/magento-horizon/compare/v1.11.0...v1.12.0) (2026-12-10)


### Features

* basket links for AI agents ([da9f99d](https://github.com/byte8io/magento-horizon/commit/da9f99dd184c0596ecd3b6ef0b01fdfc46ffce73))

## [1.11.0](https://github.com/byte8io/magento-horizon/compare/v1.10.1...v1.11.0) (2026-12-07)


### Features

* add to basket from the assistant chat ([afa53e4](https://github.com/byte8io/magento-horizon/commit/afa53e4abd9b05a09d2ced87754bd56f5ca57cf4))

## [1.10.1](https://github.com/byte8io/magento-horizon/compare/v1.10.0...v1.10.1) (2026-11-24)


### Bug Fixes

* assistant knows every attribute the product page shows ([d947edc](https://github.com/byte8io/magento-horizon/commit/d947edcd7f27b141558a4933628940857ef469df))
* first configurable product of a store view carried the previous view's option labels ([ed6f188](https://github.com/byte8io/magento-horizon/commit/ed6f1884714ffb220421ec8c395ce6f15338647d))

## [1.10.0](https://github.com/byte8io/magento-horizon/compare/v1.9.0...v1.10.0) (2026-11-23)


### Features

* allow the assistant's browser-check frame in the storefront CSP ([3d2659e](https://github.com/byte8io/magento-horizon/commit/3d2659ec989445c3e353e17e85044de070d2cc7b))


### Bug Fixes

* horizon:reindex fails with "Area code is not set" ([1824d8d](https://github.com/byte8io/magento-horizon/commit/1824d8d15debab4b5123f892266be1cfe27b4af9))
* reindex during setup:upgrade no longer fails on store emulation ([79b4fa6](https://github.com/byte8io/magento-horizon/commit/79b4fa6f86f54d95f2da277072c7a9ee052ef637))

## [1.9.0](https://github.com/byte8io/magento-horizon/compare/v1.8.1...v1.9.0) (2026-11-19)


### Features

* connect each store view to its own Horizon store ([2aa9b81](https://github.com/byte8io/magento-horizon/commit/2aa9b81c345a1cbcb15190d20f93c6be6f574f8d))
* delivery days Mon-Fri / Mon-Sat / every day, and day-count-only estimates ([a11b511](https://github.com/byte8io/magento-horizon/commit/a11b511cb63cb85f545b3016994d6b566385ebd0))
* integration diagnostics for support agents behind a dedicated diagnostics key ([c7ad8ee](https://github.com/byte8io/magento-horizon/commit/c7ad8eeb8dd698eb2eff0deb87f3d3c027c68710))
* per-product handling time and a handling range on delivery estimates ([760171e](https://github.com/byte8io/magento-horizon/commit/760171e909cbfbeb396888799489a0ed96eca3ff))
* report authorised payments as authorized, not unpaid ([1af3b3c](https://github.com/byte8io/magento-horizon/commit/1af3b3c6323a61f6d9f8cc2443303f26101e86af))

## [1.8.1](https://github.com/byte8io/magento-horizon/compare/v1.8.0...v1.8.1) (2026-11-12)


### Bug Fixes

* selected Knowledge Pages spend the budget on FAQ and policy pages first ([a2d2935](https://github.com/byte8io/magento-horizon/commit/a2d29350d3e4cef3582f14c8a0ce2366ae5a8aca))

## [1.8.0](https://github.com/byte8io/magento-horizon/compare/v1.7.0...v1.8.0) (2026-11-12)


### Features

* widget position and edge offsets; hand-picked Knowledge Pages up to 12k chars ([3a2f824](https://github.com/byte8io/magento-horizon/commit/3a2f82495c7bc98684fa4aaa8d3147948a407730))

## [1.7.0](https://github.com/byte8io/magento-horizon/compare/v1.6.0...v1.7.0) (2026-11-11)


### Features

* hand-picked Knowledge Pages may be disabled CMS pages ([2f32c9e](https://github.com/byte8io/magento-horizon/commit/2f32c9e79a69b7570247ce1a2cb2133000f94130))
* load the assistant widget only after a configured cookie exists ([291af72](https://github.com/byte8io/magento-horizon/commit/291af728984f98ec58deda6b3f8c97ccce0f5cbc))

## [1.6.0](https://github.com/byte8io/magento-horizon/compare/v1.5.0...v1.6.0) (2026-11-11)


### Features

* catalog write endpoints — products, bulk products, categories, attribute options, attributes ([87de3f0](https://github.com/byte8io/magento-horizon/commit/87de3f0e4a667e1b378ae6b0baafd832dc019dcb))
* sales and customer write endpoints behind sales:write and customers:write ([beb07d3](https://github.com/byte8io/magento-horizon/commit/beb07d3f052a88d125301a07039940ad224f73e3))
* write key, scopes and the first write endpoint (CMS pages) ([f7ffd3a](https://github.com/byte8io/magento-horizon/commit/f7ffd3ac71908ed92abe4a5b52b011799a700be6))


### Bug Fixes

* refuse product attributes outside the product's attribute set ([214ad4a](https://github.com/byte8io/magento-horizon/commit/214ad4a41ff9b6104d954b64313e93fb3f48c7c0))

## [1.5.0](https://github.com/byte8io/magento-horizon/compare/v1.4.0...v1.5.0) (2026-11-03)


### Features

* expose the AI Visibility report to the gateway ([da6bf07](https://github.com/byte8io/magento-horizon/commit/da6bf0723c61dd1fdedb375a3e497e8f1d481289))
* free-shipping threshold, minimum order and multilingual policy pages in store info ([fd24a17](https://github.com/byte8io/magento-horizon/commit/fd24a17d0a1cb69b992e705c29348ebad8abd256))
* report robots.txt source and related modules in the health endpoint ([b247649](https://github.com/byte8io/magento-horizon/commit/b2476498ea5924b9bdfbf9f6efc7c619b14e1c40))


### Documentation

* AI readiness facts in the feature list ([4e20905](https://github.com/byte8io/magento-horizon/commit/4e209056f02936f3d03168193c3597d715fdd7ca))
* reorder composer module list ([de6dc8c](https://github.com/byte8io/magento-horizon/commit/de6dc8c6f54fc45394c7b1a011d3fdf72592afed))

## [1.4.0](https://github.com/byte8io/magento-horizon/compare/v1.3.2...v1.4.0) (2026-10-27)


### Features

* content search API — CMS pages and Magefan Blog posts for AI agents ([f7b4bef](https://github.com/byte8io/magento-horizon/commit/f7b4befe5901a972a5101a464ee69eb48163812a))
* pass the store view locale to the assistant widget ([53c3aef](https://github.com/byte8io/magento-horizon/commit/53c3aefa9d7b9c8ab11a2b4fd9762493811bf7c5))

## [1.3.2](https://github.com/byte8io/magento-horizon/compare/v1.3.1...v1.3.2) (2026-10-26)


### Bug Fixes

* API key field is masked and never self-generated ([6fb738a](https://github.com/byte8io/magento-horizon/commit/6fb738ae3d534e402da067e840d725fa1020ec09))
* default Gateway URL to https://horizon.byte8.io ([65aab74](https://github.com/byte8io/magento-horizon/commit/65aab7422c9b0b97fb1f4e8a878b2c6cdd4d3a25))
* reindex no longer dies on catalogues without the sample-data attributes ([263453d](https://github.com/byte8io/magento-horizon/commit/263453dcd9dd742dbda57d5c836b896eae982ed9))

## [1.3.1](https://github.com/byte8io/magento-horizon/compare/v1.3.0...v1.3.1) (2026-10-24)


### Bug Fixes

* report the installed package version from composer.json in /health ([4e3ec6f](https://github.com/byte8io/magento-horizon/commit/4e3ec6fed25ab14ed376b66b5aee30e35e126c46))


### Documentation

* fix documentation links to include the /docs/ route segment ([085c755](https://github.com/byte8io/magento-horizon/commit/085c755bc103e4871f27797e1c72b8e8b317c5cb))

## [1.3.0](https://github.com/byte8io/magento-horizon/compare/v1.2.1...v1.3.0) (2026-10-20)


### Features

* absolute storefront url on product search and detail responses ([4234b15](https://github.com/byte8io/magento-horizon/commit/4234b150198015c66d8202fe190d168b99469c0b))
* delivery estimates — shipments, tracking and arrival dates on orders ([6436a1a](https://github.com/byte8io/magento-horizon/commit/6436a1a31612ff36faaa846c237b69c6bd97cd4f))
* expose tax settings in store-info ([2be0680](https://github.com/byte8io/magento-horizon/commit/2be06806ac588147e8476a4513c4150f44d22fe5))
* invoices, credit memos and cancellation facts on order detail ([0725a1f](https://github.com/byte8io/magento-horizon/commit/0725a1f5791c384e10a01d050a4c01e3791e5cb1))
* payment summary on order detail ([4b24ec1](https://github.com/byte8io/magento-horizon/commit/4b24ec16971ee5bd983e1194d64b65c02362fafb))
* product reviews for AI agents and the assistant ([c77d1c1](https://github.com/byte8io/magento-horizon/commit/c77d1c118669083795f946179ac37ee079611d8b))
* register the flat AI index as a native Magento indexer ([a940a01](https://github.com/byte8io/magento-horizon/commit/a940a01344d02826c00e3645fa5859e3a7470c68))
* shipping estimate + store-info endpoints for the AI assistant ([500c811](https://github.com/byte8io/magento-horizon/commit/500c81133e14fbb97cdabaf9c5f339a2a89c7bf6))
* shipping estimate reports why free shipping applies ([368d64d](https://github.com/byte8io/magento-horizon/commit/368d64d4556c3b115880241a70e1c5ff075878a2))
* shopper-friendly search and composite product prices ([5815cd7](https://github.com/byte8io/magento-horizon/commit/5815cd7ff8525fbb4d53391e5e04863f23a3aab8))
* sold_qty on the product index and ranked search ([584ca21](https://github.com/byte8io/magento-horizon/commit/584ca2182ee3a028016af515e5e4b052697de98e))

## [1.2.1](https://github.com/byte8io/magento-horizon/compare/v1.2.0...v1.2.1) (2026-09-26)


### Documentation

* public README — product links, install, config, architecture ([8930ade](https://github.com/byte8io/magento-horizon/commit/8930adee1833e56ef96860b5f4c729f8ba8d6868))

## [1.2.0](https://github.com/byte8io/magento-horizon/compare/v1.1.0...v1.2.0) (2026-09-26)


### Features

* AI Shopping Assistant storefront widget integration ([dd2f3f0](https://github.com/byte8io/magento-horizon/commit/dd2f3f0921e102e47e6553bc6649be3ae03a386a))


### Bug Fixes

* relax byte8/module-core constraint to allow 3.x ([605131f](https://github.com/byte8io/magento-horizon/commit/605131f820963949d0a96ef636a2ebfbe0511cd1))

## [1.1.0](https://github.com/byte8io/magento-horizon/compare/v1.0.0...v1.1.0) (2026-06-15)


### Features

* outbound catalog-invalidation webhooks + category/stock observers + MSI plugin ([a73cfb0](https://github.com/byte8io/magento-horizon/commit/a73cfb0fa588ded723c47a04226062891f54f6b7))


### Bug Fixes

* flatten ACL to avoid duplicate Magento_Config::config ([16e6059](https://github.com/byte8io/magento-horizon/commit/16e6059c8af2091dc957b48efd21e12506b92ce5))
