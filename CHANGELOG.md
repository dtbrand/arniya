# Changelog — DT Brand's & Jai Hanuman Tex

All notable changes are documented here. The repo uses
[Release Please](https://github.com/googleapis/release-please) (`.github/workflows/release-please.yml`,
`release-please-config.json`, `.release-please-manifest.json`) with
[Conventional Commits](https://www.conventionalcommits.org/) enforced by
`commitlint.config.js` — commit messages feed this changelog and the releases.

Project started 2026-08-14; **1,229 commits** as of 2026-09-13.

## [1.1.0](https://github.com/dtbrand/arniya/compare/dtbrand-arniya-v1.0.0...dtbrand-arniya-v1.1.0) (2026-12-23)


### Features

* add audited WhatsApp template deletion ([caba816](https://github.com/dtbrand/arniya/commit/caba8165973c4dae2843caef033f7ca252b6d10a))
* add audited WhatsApp template editor ([2b212b6](https://github.com/dtbrand/arniya/commit/2b212b6875afec7bbc2d5463a740718bec3a5ca9))
* add WhatsApp inbound admin inbox ([50fc36c](https://github.com/dtbrand/arniya/commit/50fc36cca10ddb7f71a8c554c7dad0213bce87ec))
* **admin:** add secure email password recovery ([7999ce9](https://github.com/dtbrand/arniya/commit/7999ce96e9720769f4e5416424436adc1c6f6a49))
* **auth:** add secure customer email password recovery ([c7e60ef](https://github.com/dtbrand/arniya/commit/c7e60ef1090781f6bf604041011162073275d02b))
* **inventory:** show receipt cost coverage ([281a6a9](https://github.com/dtbrand/arniya/commit/281a6a9ab855308cfd8a3dfbd7313f05206822b8))
* **inventory:** track receipt suppliers ([aa1ffcf](https://github.com/dtbrand/arniya/commit/aa1ffcfd9ca33ac060334fc3a9ba5e0852c13c8a))
* **public:** add index.html landing page to resolve root 404 ([9d68f22](https://github.com/dtbrand/arniya/commit/9d68f223d254baf6c7d865f2719196a886d543c0))
* **reports,reviews:** link PWA manifest, modernize typography hierarchy, and add dynamic filemtime cache-busting across reports and reviews suites ([52c443b](https://github.com/dtbrand/arniya/commit/52c443bf4614c89053ef75843b5aae54bca345e8))
* **system:** add health latency sparkline ([0762f3e](https://github.com/dtbrand/arniya/commit/0762f3e646575f923d0577e8d39bf3ac4ef67aaa))
* **system:** persist privacy-bounded health history ([1190768](https://github.com/dtbrand/arniya/commit/11907680961ad16ba3fddbc1c0c4c31718d3de13))


### Bug Fixes

* accept custom developer HMAC signatures ([764ac48](https://github.com/dtbrand/arniya/commit/764ac482e318aa9c9e8aaf9006473bd3581212f9))
* **admin:** confirm sensitive account actions ([f545e76](https://github.com/dtbrand/arniya/commit/f545e76d60227b0226cf15483dab78a469762d92))
* **admin:** distinguish dashboard read failures ([0016bf8](https://github.com/dtbrand/arniya/commit/0016bf810536fe2e79e69a0eaf90df2b26cc0625))
* **admin:** encode refund order references ([96a19a0](https://github.com/dtbrand/arniya/commit/96a19a0ab18c1d923f871d82bb393b7b59c722b1))
* **admin:** filter customer order stream ([ff6fce2](https://github.com/dtbrand/arniya/commit/ff6fce2b9d8c7e7283bd498b4f03b62437964819))
* **admin:** guard unsupported cron and notification retries ([c513fff](https://github.com/dtbrand/arniya/commit/c513fff30b459a70512729879cf91f3316c2b017))
* **admin:** harden audit filters and paginate histories ([b2f1f4e](https://github.com/dtbrand/arniya/commit/b2f1f4efb63e08690ed6ba0a044d59b03697aa56))
* **admin:** remove fabricated footer health status ([89950b2](https://github.com/dtbrand/arniya/commit/89950b286c5b2a0cf2bfee6b42efb6c3d9f7cb87))
* **admin:** report product bulk action outcomes ([5e8bdcb](https://github.com/dtbrand/arniya/commit/5e8bdcb236d60bad49f665833c505f3903a2cefe))
* **admin:** use styled confirmations across admin actions ([590ec3c](https://github.com/dtbrand/arniya/commit/590ec3c10190b95babe5b0ab012b81151a73d4dc))
* **admin:** use supported order detail links ([3afe592](https://github.com/dtbrand/arniya/commit/3afe592e6e58c597f7fd5b8519549aac3aaad95a))
* **admin:** validate audit detail record ids ([367b094](https://github.com/dtbrand/arniya/commit/367b0943ff2f708e3be3765528c48718286b77d9))
* **admin:** validate inventory and report filters ([b1ebbde](https://github.com/dtbrand/arniya/commit/b1ebbde57a941ba4270eec7d92d462878be57d89))
* **admin:** validate malformed form and query inputs ([52ebc74](https://github.com/dtbrand/arniya/commit/52ebc7455cf668c1af6f282be25f7da229af6f7d))
* **admin:** validate notification and review filters ([4d5759a](https://github.com/dtbrand/arniya/commit/4d5759ab748c44a69fc132555805149bb1c84f3e))
* **admin:** validate payment and pricing query filters ([d37e6b4](https://github.com/dtbrand/arniya/commit/d37e6b4a512aaa5368204305f189513c52d10650))
* **admin:** validate payment recovery filters ([b77aa69](https://github.com/dtbrand/arniya/commit/b77aa695cc8b780f270f2688f2711e1751035d7d))
* **admin:** validate permission role selector ([fcd0743](https://github.com/dtbrand/arniya/commit/fcd0743367b025de5b67511291bf18c2195c7cf3))
* **admin:** validate remaining marketing and report filters ([af412a3](https://github.com/dtbrand/arniya/commit/af412a31b4c70fc17b89cfb83f76f16792147ef8))
* align admin new arrivals with curated list ([e01f964](https://github.com/dtbrand/arniya/commit/e01f964ddf707daf8c8bf1a18cb58ecd139abbb0))
* align backup actions with admin roles ([88c8ef4](https://github.com/dtbrand/arniya/commit/88c8ef430f8f27d9c76e92f9f7a2bd7f8bfcbe8e))
* align checkout pricing with verified KYC role ([cef5e6d](https://github.com/dtbrand/arniya/commit/cef5e6d147e5f7bc428dd9c39eecfad5fa4d870a))
* align order filters with stored methods ([d4a16fb](https://github.com/dtbrand/arniya/commit/d4a16fb72bf785553d4c4a65754d14e7ed597c93))
* align payment, CRM, and catalog UI with saved data ([475e05a](https://github.com/dtbrand/arniya/commit/475e05ac368d72f5ce772469553efd4a09e8b427))
* align refund filters with saved methods ([9cdabfb](https://github.com/dtbrand/arniya/commit/9cdabfb3eb7fb6c3803e0d7e40e24cb655e19848))
* align report export permissions and API docs ([222c68b](https://github.com/dtbrand/arniya/commit/222c68b7a0b636803db7708523a622ed7ecbdc3b))
* align sales reports with order schema ([e647e94](https://github.com/dtbrand/arniya/commit/e647e94d49732438729990dabcae5bd9de911e29))
* align shipping label API origin settings ([255fb3d](https://github.com/dtbrand/arniya/commit/255fb3d48763cdb30fb7eb9ac7163d0621ca3100))
* **auth-ui:** remove fake recovery success states ([0de261f](https://github.com/dtbrand/arniya/commit/0de261f650afc376129439981736f096814e127b))
* **auth:** consume reset tokens atomically ([cab7e29](https://github.com/dtbrand/arniya/commit/cab7e292ea7248cff6fc27e0a734ed2a46aae0d1))
* **auth:** require verified KYC for trade sessions ([6e40c22](https://github.com/dtbrand/arniya/commit/6e40c22631f733ca4eb423f4acc84002420d5199))
* avoid ambiguous ledger customer matching ([aad21a4](https://github.com/dtbrand/arniya/commit/aad21a4fe4de9db50fe7ddc31881c4e3f3767239))
* avoid result sets in item total migration ([8e7bccf](https://github.com/dtbrand/arniya/commit/8e7bccfaa0202ba303822ecc248d9283d0ce99c5))
* **b2b:** require confirmation and honor reseller MOQ ([3c4039d](https://github.com/dtbrand/arniya/commit/3c4039da43e90abef24077a294e5368520e327e7))
* backfill legacy order item totals ([253b63d](https://github.com/dtbrand/arniya/commit/253b63d6c65c84bc2ff1ead8dcbd4dcf86a7375f))
* **backups:** match escaped MySQL schema grants ([c903d4f](https://github.com/dtbrand/arniya/commit/c903d4f62bfddc5b472bb3eb7beff4282b4ed6ed))
* **backups:** reject omitted database objects ([60b3ac8](https://github.com/dtbrand/arniya/commit/60b3ac879b522907d9ed97fee22f4b213e2e50d8))
* **backups:** snapshot consistent database state ([6693c97](https://github.com/dtbrand/arniya/commit/6693c971904b0125f522e9a2be8c9f5e66ed8c73))
* **backups:** verify object metadata visibility ([83ac14d](https://github.com/dtbrand/arniya/commit/83ac14d7b6e431899d0354ded1d936afaff76423))
* bind coupon previews to verified shopper identity ([5c5d256](https://github.com/dtbrand/arniya/commit/5c5d25689cc9a458fe87e3a56b903d82cf404e56))
* **catalog:** enforce variant floor on product stock edits ([d75ed96](https://github.com/dtbrand/arniya/commit/d75ed9615db22f45791f90b38743ddb91ac41cfa))
* **catalog:** protect aggregate inventory paths ([25d003d](https://github.com/dtbrand/arniya/commit/25d003d0355bdbb6524f750fdc27e49b539f3b7b))
* **catalog:** verify product status updates ([d766250](https://github.com/dtbrand/arniya/commit/d766250d5a6283c785c7619540badf4cbbb95163))
* **checkout:** enforce unique order idempotency ([face8fb](https://github.com/dtbrand/arniya/commit/face8fb12b2c4efafd190968e9b704db700307f9))
* clarify developer telemetry coverage ([0bdc7c3](https://github.com/dtbrand/arniya/commit/0bdc7c3858dbc3f4b05567a40c1b1ff52f0865e6))
* clarify manual system log retention ([f48556c](https://github.com/dtbrand/arniya/commit/f48556c8767f51f990c6a2b8526245e5420850c5))
* close customer session and stock audit gaps ([2fe40d2](https://github.com/dtbrand/arniya/commit/2fe40d29f1f1c5efa4d74cf9ee056c95aba92003))
* **cms:** enforce marketing publish permissions ([186317e](https://github.com/dtbrand/arniya/commit/186317e8498b8fc7884df05a5a815025377c38c4))
* complete admin report and payment recovery workflows ([b294f0a](https://github.com/dtbrand/arniya/commit/b294f0abb6b1b734b8c0ee67f2718e947073ac9c))
* complete retailer application approval flow ([066b02a](https://github.com/dtbrand/arniya/commit/066b02a49dbdf7cda505565fc3f5cb426eb1f4d1))
* connect CMS homepage layout to storefront ([5218949](https://github.com/dtbrand/arniya/commit/5218949b653b948f4357865d24326a42be063a32))
* count only stored files in storage metrics ([d513742](https://github.com/dtbrand/arniya/commit/d513742aad57cd2641bfaaf86df447af75be2f23))
* **data:** protect customer and payment records ([d5dea60](https://github.com/dtbrand/arniya/commit/d5dea60b224e5f3f4330769e94068fe1d6987363))
* **db:** add customer notes migration ([e1355a5](https://github.com/dtbrand/arniya/commit/e1355a557a9f505c59dac63210234ed4739ef0d6))
* **deploy:** add assets binding to wrangler.toml for explicit directory resolution ([e34e642](https://github.com/dtbrand/arniya/commit/e34e642208dd7dcab9714ec2392e9722b9a17242))
* **deploy:** add both wrangler.toml and wrangler.json for reliable static asset detection ([fa8f4b1](https://github.com/dtbrand/arniya/commit/fa8f4b146292e94ab5f6c9fdee3c0ffd21514cb7))
* **deploy:** exclude runtime sessions from release zips ([92ff24f](https://github.com/dtbrand/arniya/commit/92ff24f1d3f9c4d17f09f1a972d640579f9eef54))
* **deploy:** include all public storefront routes ([59f2f15](https://github.com/dtbrand/arniya/commit/59f2f1509e3ad584d3ff5c4803dffcf11567ea0e))
* **deploy:** remove asset binding to satisfy assets-only worker requirements ([a095f15](https://github.com/dtbrand/arniya/commit/a095f154fe6260315cbfb00d653a26a0a66bd4a6))
* **deploy:** restrict FTPS manifest to tracked files ([c300536](https://github.com/dtbrand/arniya/commit/c30053685944964fab817553f5829edbe9062222))
* **developer:** hide unauthenticated cURL templates ([57dabbb](https://github.com/dtbrand/arniya/commit/57dabbb5819f7ea262e24555cd79e792301bbab5))
* **developer:** include required cURL parameters ([df67915](https://github.com/dtbrand/arniya/commit/df67915fd6de2653e120086eccf5062d6f3d366a))
* **developer:** reject malformed Cashfree timestamps ([e267cd5](https://github.com/dtbrand/arniya/commit/e267cd559d66155b10d09e8578cd9cd05cd520b0))
* disable unavailable developer API probes ([1b40d08](https://github.com/dtbrand/arniya/commit/1b40d0856a2424d7ef58352eca50521a71bdd27b))
* disable unavailable developer queue actions ([70b0c0c](https://github.com/dtbrand/arniya/commit/70b0c0c538ecf2f2d1a691ff1b261e7dd47e1e50))
* enforce granular admin workflow permissions ([b346e01](https://github.com/dtbrand/arniya/commit/b346e01620444e5da888f13e71c6c3d2ba49288a))
* enforce public maintenance mode and ETA ([e2fb2a0](https://github.com/dtbrand/arniya/commit/e2fb2a04d03a773020d78a80d1ab7d96bd220f30))
* enforce RBAC on admin customer reads ([441a6ec](https://github.com/dtbrand/arniya/commit/441a6ec4ee8c173819d1ea961135f41e9d534f67))
* enforce trade credit and carrier lifecycle integrity ([353c105](https://github.com/dtbrand/arniya/commit/353c1052834987e054610063d4aa8cb7815fe935))
* exclude dual-status cancellations from stock history ([8c116a7](https://github.com/dtbrand/arniya/commit/8c116a72ca1fc02db4a022905865e8d318caca5a))
* exclude PHPUnit cache from production packages ([1c2a753](https://github.com/dtbrand/arniya/commit/1c2a75370c894856705be1e9140f4c20b3dbc171))
* exclude unpaid and returned sales from badges ([abab1a2](https://github.com/dtbrand/arniya/commit/abab1a2c1adbed1defa10caaa2727189bd08e07d))
* expose API key registry read failures ([16980bf](https://github.com/dtbrand/arniya/commit/16980bf7762c95dacfa301fa1f99ba1561d29e22))
* expose backup storage read state in API ([270e743](https://github.com/dtbrand/arniya/commit/270e74342a97314a76698b9d0c46a713e6e64f12))
* expose feature flag registry read status ([390f8ec](https://github.com/dtbrand/arniya/commit/390f8ec5d1304915c43c046c540771ad810dab05))
* expose system settings read status ([ee520ed](https://github.com/dtbrand/arniya/commit/ee520eddd30092cf824e1c4a266b6461f5231f2f))
* fail closed on cart persistence errors ([d64a065](https://github.com/dtbrand/arniya/commit/d64a06577b7a5fd995e019a6ceb4bcd5ed42ea2f))
* fail closed on destructive admin writes ([200c639](https://github.com/dtbrand/arniya/commit/200c639ad8d3bc48dddc326e89a68e2ec7167f28))
* fail closed on retailer KYC storage errors ([076abf5](https://github.com/dtbrand/arniya/commit/076abf5609271a8e967e48cdef4ccc952c7e5582))
* guard admin payment and attribute reads ([7a4fa97](https://github.com/dtbrand/arniya/commit/7a4fa972c157b34c70dee19c11002e4ea0ef19b9))
* guard customer GST verification and complete report ranges ([2f3330b](https://github.com/dtbrand/arniya/commit/2f3330b12f3ad65168bc3205cf3ee68efb2342b8))
* harden customer credit and catalogue workflows ([18d728f](https://github.com/dtbrand/arniya/commit/18d728f2330e893dd3edce09adbee8ef6d5e67c7))
* honor configured order number prefix ([bcadf31](https://github.com/dtbrand/arniya/commit/bcadf31eb0f451d78734232694d762720a76dc4c))
* honor explicit maintenance mode setting ([5746b46](https://github.com/dtbrand/arniya/commit/5746b46bf3ec87f848bc87738ce815eb107c6c89))
* import coupon permission manager namespace ([3abba04](https://github.com/dtbrand/arniya/commit/3abba04f0ba0e722ff036012e921b32cb42c6383))
* import homepage layout class in storefront ([845e5fa](https://github.com/dtbrand/arniya/commit/845e5fafa28dea12ac452c9fa15e21f96259a965))
* include retail KYC reviews in admin queue ([7e848a5](https://github.com/dtbrand/arniya/commit/7e848a5ed408509a49bccf67836e691a0cd2b4af))
* **integrations:** mask normalized secret values ([ad2b1e2](https://github.com/dtbrand/arniya/commit/ad2b1e2aa6294877e043c9c342dd93be6b3fbb69))
* **integrations:** separate storage outages from demo data ([4d794b5](https://github.com/dtbrand/arniya/commit/4d794b507ee187f6bff3a0c5e73227332e94393c))
* **inventory:** lock reserved full-set variants ([4b44f97](https://github.com/dtbrand/arniya/commit/4b44f97cd7b249bf406261569bc9017f16a0c880))
* **inventory:** make manual stock changes retry-safe ([11e98dc](https://github.com/dtbrand/arniya/commit/11e98dcedbffb7b284a0651afab917b490aca0f3))
* **inventory:** make stock receipt retries idempotent ([12a3df2](https://github.com/dtbrand/arniya/commit/12a3df2da1718b52d11c2ad86f15c44dc23801fd))
* **inventory:** protect reserved products from deletion ([aeeee54](https://github.com/dtbrand/arniya/commit/aeeee54d34818740287d657522c0c418c4aa9271))
* **inventory:** protect variant stock from aggregate reductions ([86b1fdd](https://github.com/dtbrand/arniya/commit/86b1fdd4dfd5c8d1147a6507a083c9ec5935d4a5))
* **inventory:** search structured receipt suppliers ([cfffbe7](https://github.com/dtbrand/arniya/commit/cfffbe7b41ef90b04839fd1e6183ca8d40268ed1))
* keep inbox search paging older conversations ([70f64e2](https://github.com/dtbrand/arniya/commit/70f64e2f0a796b76553a76baf9916bdec553dcbf))
* keep retailer GST business data consistent ([0b84021](https://github.com/dtbrand/arniya/commit/0b840214ed150c636a1f1a20e4c4c59f5ae111ea))
* label developer API key registry as unavailable ([af31038](https://github.com/dtbrand/arniya/commit/af31038ceeb724af9df8a619e171e7d827a0aab8))
* make coupon migration work on MySQL 8 ([8206585](https://github.com/dtbrand/arniya/commit/8206585f300556877013b83c85463523a5b6ec03))
* make coupon, payment queue, and RBAC audit flows fail closed ([95b6fee](https://github.com/dtbrand/arniya/commit/95b6feeceb3573105ba4281a966c0246d1f7cef7))
* make customer account ledgers accurate ([bbedd96](https://github.com/dtbrand/arniya/commit/bbedd969dcbd2d6463f64343aebdd23776205d82))
* map archive actions to dedicated permissions ([8a7c2b6](https://github.com/dtbrand/arniya/commit/8a7c2b68d307b8d4975951afffde11f36255b407))
* mark unmeasured integration probes unknown ([069f7f0](https://github.com/dtbrand/arniya/commit/069f7f09000ecf5b3f002cf62f07a32ef92d1fc2))
* **marketing:** align discount rules with checkout ([da37255](https://github.com/dtbrand/arniya/commit/da37255133eafdba8f989c04cd9ee8874a1b9da5))
* **marketing:** keep coupon outage data truthful ([6091058](https://github.com/dtbrand/arniya/commit/609105884222bbeffc9c5841d7e32691315a4fc0))
* **marketing:** surface content read failures in admin ([60fd12f](https://github.com/dtbrand/arniya/commit/60fd12fa740e76fba26f0527e07d24914beb2d30))
* **notifications:** keep outage state separate from demo data ([d4b0c97](https://github.com/dtbrand/arniya/commit/d4b0c9799c32b7c7593c5a7427b06a8c1e7cc9f3))
* open complete customer ledger from order details ([a1b930c](https://github.com/dtbrand/arniya/commit/a1b930cb14cd963593448da8125e9f4245856081))
* **orders:** disambiguate numeric order references ([553d27a](https://github.com/dtbrand/arniya/commit/553d27ae3a1423c119e1824f5f999ab86eaa95e6))
* **orders:** prioritize order numbers for notes ([6b7a41c](https://github.com/dtbrand/arniya/commit/6b7a41c5d7fc8ed1f127527fa99a15517a4e9fbc))
* **orders:** reserve active full-set variants only ([96b1861](https://github.com/dtbrand/arniya/commit/96b1861c95723c62b903a0326a71054c4aee9be8))
* **payment:** reconcile duplicate provider captures ([19aeb21](https://github.com/dtbrand/arniya/commit/19aeb21602e23221b0446f96a8f4064cba3d9d61))
* **payments:** add audited captured payment recovery ([43f252f](https://github.com/dtbrand/arniya/commit/43f252f26715a310ecef38a10933b2dc46f3249f))
* **payments:** block retries after captured payment ([3472221](https://github.com/dtbrand/arniya/commit/34722211a6474a760e6b8f64381e8dd478c0e195))
* **payments:** clarify wallet request review ([cc6da9f](https://github.com/dtbrand/arniya/commit/cc6da9fdecd4953c79dbe22b18e435c3d80b81fd))
* **payments:** map provider verification statuses ([2c66a44](https://github.com/dtbrand/arniya/commit/2c66a44306e4dce428ac2f4e7f9858342f6f735e))
* **payments:** paginate wallet review queue ([bec4694](https://github.com/dtbrand/arniya/commit/bec4694c088f5a4155cbdd7aa09c9a909354d963))
* **payments:** preserve partial Cashfree captures ([4de0eed](https://github.com/dtbrand/arniya/commit/4de0eed01aac06b80df01e629f9a0d46ebdb33ce))
* **payments:** preserve submitted UPI reviews through expiry ([f70de03](https://github.com/dtbrand/arniya/commit/f70de03451597d586a0705e46e4bd8ebb80d158b))
* **payments:** preserve verified captures on settlement failure ([4f0e5f9](https://github.com/dtbrand/arniya/commit/4f0e5f9de49ea5f27242a7450ffc4b549179b021))
* **payments:** scan Cashfree payment attempts ([18749fd](https://github.com/dtbrand/arniya/commit/18749fdbd63abb1e0cb5a9edce1f9567863e055c))
* **payments:** verify Cashfree capture currency ([9aa4be9](https://github.com/dtbrand/arniya/commit/9aa4be9d28c1692b3074d3cc784f3d6819135fab))
* **payments:** verify Cashfree payment amounts ([d73e87d](https://github.com/dtbrand/arniya/commit/d73e87d788f6e7d5e04264b21fbbe2bb522bb566))
* preserve combined return filters ([67a75c7](https://github.com/dtbrand/arniya/commit/67a75c71e62380e8696ff5e2e32d404a0b89b516))
* preserve guest cart on legacy authentication ([a9a21b9](https://github.com/dtbrand/arniya/commit/a9a21b992a475d6c55d824ea12f7577514c012ec))
* preserve notification forms after failed test dispatch ([4462224](https://github.com/dtbrand/arniya/commit/44622244595e16475ba7eb3bb2b8460d4f0ab459))
* preserve retailer KYC business names ([5ddae5b](https://github.com/dtbrand/arniya/commit/5ddae5be6cdd8b059dd1ae2cb09415b90d628b29))
* preserve tax identity across profile saves ([f1cc1dc](https://github.com/dtbrand/arniya/commit/f1cc1dcda7b0da409457d410b31ecd1d1ba30bc4))
* prevent homepage section create overwrites ([34f5ce9](https://github.com/dtbrand/arniya/commit/34f5ce9623b15b1612248caf21851d9222bd7be8))
* preview announcements by placement ([b5e36f9](https://github.com/dtbrand/arniya/commit/b5e36f9f40348219f0bd2a72776283bce237f1f3))
* purge nested application cache files ([368e32d](https://github.com/dtbrand/arniya/commit/368e32d1509de5c59049a13976fbc696dd2320b0))
* rate-limit public retailer KYC checks ([51d4605](https://github.com/dtbrand/arniya/commit/51d46056b84c10013b1d454f67f045801a22391f))
* re-review changes to trade identity ([dcd3afc](https://github.com/dtbrand/arniya/commit/dcd3afcd5705878b7c0450af5887250c1ff22012))
* reconcile payment and wallet ledgers safely ([cf33837](https://github.com/dtbrand/arniya/commit/cf33837e99147430a15b83e4a3abdf52a1395efb))
* reconcile refund queue against payment totals ([005d8c4](https://github.com/dtbrand/arniya/commit/005d8c4a8f2ab5e46f98e6b9ca3938a1a81a2257))
* refresh customer phone lookup status ([b6ce4ba](https://github.com/dtbrand/arniya/commit/b6ce4ba8d7bef30e3e8dece0ab1ce82bd20f8c36))
* reject inert general system settings ([fc3d47d](https://github.com/dtbrand/arniya/commit/fc3d47d4d5f4aaf550d44b1328eb68e9a082d219))
* reject malformed order export query values ([61e9f3b](https://github.com/dtbrand/arniya/commit/61e9f3bf182c03611a17e3aa546303fcd5c28980))
* reject schedules for unhandled cron jobs ([b38222a](https://github.com/dtbrand/arniya/commit/b38222a9c02ce2b5e08b8baa6fe00e6482c6eb6d))
* reject stale marketing content updates ([e10e717](https://github.com/dtbrand/arniya/commit/e10e7170770456148e7ca2893891b17098816336))
* remove synthetic WhatsApp preview data ([9ade91d](https://github.com/dtbrand/arniya/commit/9ade91ddb847d92badb360cc2a19ddb11048ab82))
* render saved company profile in order summaries ([e800b2d](https://github.com/dtbrand/arniya/commit/e800b2d20a7d71f0ec698b908f56bc8ab0376656))
* render saved store identity in storefront header ([ca17121](https://github.com/dtbrand/arniya/commit/ca171218fee2439eb2efd23f3cc0e7c6e0b28ade))
* repair customer states, inactive stock edits, and CMS route ([dabd3d2](https://github.com/dtbrand/arniya/commit/dabd3d23f43bcacbcb866b793b5810e3c9df633b))
* report admin bulk and provider availability ([a2f9ee1](https://github.com/dtbrand/arniya/commit/a2f9ee1b50d8da1e83970cc05049add4e55475ae))
* report backup archive read state accurately ([9887100](https://github.com/dtbrand/arniya/commit/98871000b2a207aa06a1fd8038899edae8087544))
* report incomplete system log reads ([c1d0265](https://github.com/dtbrand/arniya/commit/c1d026567ef5a8f363a5fb64ac2998da342d8470))
* report partial review moderation results ([929cc31](https://github.com/dtbrand/arniya/commit/929cc312e6ad1efcf24157f20aa56186825d385c))
* report real developer migration ledger state ([9d54b6e](https://github.com/dtbrand/arniya/commit/9d54b6e177788d67f898b033486472446df45d04))
* report retailer KYC verification consistently ([f8ca69b](https://github.com/dtbrand/arniya/commit/f8ca69b8c478b61b4042fbf62d865a448bac620f))
* report stale content deletes accurately ([cdf0f2a](https://github.com/dtbrand/arniya/commit/cdf0f2a8ed23b05999aa7ec35e9700d4e75c7e0f))
* **reports:** align item total labels ([10a3a18](https://github.com/dtbrand/arniya/commit/10a3a1891029ca73d95341f8166d2efb8800a646))
* **reports:** label recorded order value accurately ([02bedf1](https://github.com/dtbrand/arniya/commit/02bedf1d8683f16420f889b37847e03e8f93c39b))
* **reports:** label saved order totals accurately ([40efda5](https://github.com/dtbrand/arniya/commit/40efda550fa95aebc6ef89e2b930096271870253))
* **reports:** persist expense retry keys ([89232eb](https://github.com/dtbrand/arniya/commit/89232eb8762e02ea065421b222a22c54066cedef))
* **reports:** remove unsupported EBITDA label ([0e95c02](https://github.com/dtbrand/arniya/commit/0e95c027a6bcc6b822e8194596c7830339d5686d))
* **reports:** use exact inclusive date ranges ([63f171a](https://github.com/dtbrand/arniya/commit/63f171a410090203bb41bac289b9074d4dc14d9d))
* require export permission for expense CSV ([1390266](https://github.com/dtbrand/arniya/commit/139026690a3ea2329a93d07b95bca13ab7c9bdaa))
* require KYC review after admin identity edits ([fb57866](https://github.com/dtbrand/arniya/commit/fb57866c5280d68128de62f9aef7766374ed51fa))
* require product read permission for admins ([ab7a62a](https://github.com/dtbrand/arniya/commit/ab7a62a06d54de03fe3fe8e88fbb49d4fdccf798))
* require verified KYC for trade cart pricing ([ca06476](https://github.com/dtbrand/arniya/commit/ca06476b0dec58b713597474d82eeadbe10a8b8d))
* resolve admin guard paths on catalog routes ([59a0f57](https://github.com/dtbrand/arniya/commit/59a0f570641d016b8f9cf27421c61559b088ce09))
* restore release gates on isolated candidate ([dd99710](https://github.com/dtbrand/arniya/commit/dd997104c1a5e7669772237591e5b74cc8cc1732))
* retire legacy system settings writers ([b830127](https://github.com/dtbrand/arniya/commit/b83012715191b548cafafc8fa61f3f31711961ae))
* retry failed checkout cart clears safely ([6e9ad69](https://github.com/dtbrand/arniya/commit/6e9ad69fa56fff343b17181d2831517099d0f3bf))
* **returns:** show unrecorded claim values as unknown ([9407419](https://github.com/dtbrand/arniya/commit/9407419225fcddf94489ff3f89f6c0ef4db05b01))
* **reviews:** fail closed on missing moderation rows ([8d452c8](https://github.com/dtbrand/arniya/commit/8d452c8baf6923f07a01dde76ba18c7e807f24ef))
* **reviews:** persist moderation audit atomically ([1c20332](https://github.com/dtbrand/arniya/commit/1c20332487b7c9b6b431f1314b3b6545efe7d13b))
* secure and clarify WhatsApp lead pipeline ([3e2605a](https://github.com/dtbrand/arniya/commit/3e2605a06073f8a0449d4bece3373ab916de0743))
* secure search autocomplete API rendering ([191f6d4](https://github.com/dtbrand/arniya/commit/191f6d4b4fefe9fad4c11ea6968b1d3716f20a03))
* **security:** fail closed on missing admin session records ([213f21f](https://github.com/dtbrand/arniya/commit/213f21fa2f54efbd8811f9b6daa26b3426632807))
* select requested order in shipping tracking hub ([114ba73](https://github.com/dtbrand/arniya/commit/114ba732bfd86eefad1588f2288c09e6ec30de54))
* separate developer ledger read states ([460bce1](https://github.com/dtbrand/arniya/commit/460bce182c3e032caaddc03b1ebda715794b3279))
* serialize payment intents and provider retries ([fc20e5d](https://github.com/dtbrand/arniya/commit/fc20e5d9898b0359fb14eee055104adce2b0680e))
* **settings:** align admin editors with RBAC ([5d1d2a4](https://github.com/dtbrand/arniya/commit/5d1d2a4524f4baa496fcec3a7da7931b5b0584fa))
* **shipping:** preserve status history across legacy schemas ([154104b](https://github.com/dtbrand/arniya/commit/154104bca7250853d3b598a201dc9a5d6754ee93))
* show admin trade identity review status ([4962a46](https://github.com/dtbrand/arniya/commit/4962a463106d59699cc3fb1b5607cf8761fe9b96))
* skip report helper in admin page smoke check ([182eaa2](https://github.com/dtbrand/arniya/commit/182eaa2edb1ccf99f5616d96cab7034a1456befc))
* stabilize WhatsApp inbox conversation paging ([29b798f](https://github.com/dtbrand/arniya/commit/29b798fa0c44732a43ae0c88e9b3a113aee9753e))
* **storefront:** keep quick view catalog data truthful ([9f71721](https://github.com/dtbrand/arniya/commit/9f7172131b0dc41d3d90b6d65c59778cc619f2ea))
* surface cart sync and gallery write failures ([4839e46](https://github.com/dtbrand/arniya/commit/4839e4624087d88d7f65852712a9d74ef8097b07))
* surface preferred courier setting safely ([7a69236](https://github.com/dtbrand/arniya/commit/7a69236b18a928f250c653efbf4fa1d78bd9bda3))
* surface system registry read failures ([1a64519](https://github.com/dtbrand/arniya/commit/1a64519ff85c7ca54ed0d942e2c929b3834960f9))
* synchronize saved storefront brand identity ([1d72d6c](https://github.com/dtbrand/arniya/commit/1d72d6cb27dd7bad292bdc374f6e2809ea1f0a15))
* **system:** add cron schedule controls and feedback ([c36caea](https://github.com/dtbrand/arniya/commit/c36caeab5a114179576b8881e8dd7d8fd2dd2950))
* **system:** distinguish health history outages from demo ([85ed439](https://github.com/dtbrand/arniya/commit/85ed43914cd5d4975e78ba8bbd670889d4faccf4))
* throttle public retailer KYC applications ([1efbc64](https://github.com/dtbrand/arniya/commit/1efbc641261436def3fe148fb81c0f8925d88846))
* use PDO-tracked credit receipt transactions ([4048c9d](https://github.com/dtbrand/arniya/commit/4048c9da9d60b2bdd4980ea4c8c956da57713926))
* use saved settings on maintenance page ([9ebe95b](https://github.com/dtbrand/arniya/commit/9ebe95bdbbe9053c953d626f177bf146364dd2d7))
* use saved support email on public pages ([ae503e4](https://github.com/dtbrand/arniya/commit/ae503e4f0a62606c4b1bcfad576d52d511090465))
* use saved warehouse origin on shipping sheets ([e346fe8](https://github.com/dtbrand/arniya/commit/e346fe84acedb64abfb2469f3cde7ab835d93097))
* use saved WhatsApp fallback on public pages ([dd8e369](https://github.com/dtbrand/arniya/commit/dd8e3698e260a0e6153f6cc236e937a3fab7092c))
* use saved WhatsApp settings in product exports ([ed7b630](https://github.com/dtbrand/arniya/commit/ed7b6305350ff3673093e41d6fe00d883c2f12da))
* validate banner mutation targets ([e3943f4](https://github.com/dtbrand/arniya/commit/e3943f411002882d821b525bc51445d3962dd998))
* validate developer console filters ([1834c0f](https://github.com/dtbrand/arniya/commit/1834c0fad77b2d91901b7c36c9bed546d357494e))
* validate homepage section toggle requests ([dd82bef](https://github.com/dtbrand/arniya/commit/dd82befeb3cc5c95184661c80ad021daf2e8a721))
* validate homepage section update targets ([8883d93](https://github.com/dtbrand/arniya/commit/8883d93b8014b8cbb4bed52b034b58bd2c07ff45))
* validate order document query parameters ([e97a403](https://github.com/dtbrand/arniya/commit/e97a40385e01952219f7b979662de3ab1c5bb2d7))
* validate WhatsApp enquiry link inputs ([ce68f87](https://github.com/dtbrand/arniya/commit/ce68f87904004119b49783ae78ecfa94ceb5a260))
* **variants:** make stock writes retry-safe ([e187cde](https://github.com/dtbrand/arniya/commit/e187cde0e43375fd7b2f82da80862d16e2a9703e))
* **whatsapp:** isolate demo CRM data from outages ([f97c743](https://github.com/dtbrand/arniya/commit/f97c743750fa5f026da07972a88ecf0b6e9a08b1))
* **whatsapp:** paginate broadcast audience links ([cfdb41e](https://github.com/dtbrand/arniya/commit/cfdb41edfcbd87960dab3bd4cadeba5f8fd4430b))
* **whatsapp:** require explicit marketing consent ([34d9d70](https://github.com/dtbrand/arniya/commit/34d9d707221e191f932aaacb77a441f9291ffea7))
* **wishlist:** fail closed on storage errors ([ada27f1](https://github.com/dtbrand/arniya/commit/ada27f12d0c0fb91656e4395ab28b6bde339895c))
* **wishlist:** import guest items into accounts ([b79b684](https://github.com/dtbrand/arniya/commit/b79b684cada8f5a7763f0760633decd4660756f0))
* **wishlist:** preserve guest items on lookup errors ([7ee55d0](https://github.com/dtbrand/arniya/commit/7ee55d0a1e8ae88076883ca41ff9dfb3986f2006))
* **wishlist:** reconcile account UI with storage ([2cee969](https://github.com/dtbrand/arniya/commit/2cee9692a62500ae99373459cdd08fea776bb63d))
* **wishlist:** report account read failures ([727f883](https://github.com/dtbrand/arniya/commit/727f883fc696b7117366f296194aefd5971a1f93))


### Performance Improvements

* **api:** bound unfiltered product catalog pages ([e24d5d8](https://github.com/dtbrand/arniya/commit/e24d5d8fba11a61885a2504b46570d9375eb913b))
* **storefront:** avoid duplicate catalog bootstrap ([895f2c8](https://github.com/dtbrand/arniya/commit/895f2c82dd7b9774b47d730fb8710a248cb9a466))


### Miscellaneous Chores

* **deploy:** add explicit deploy script to package.json ([59346ed](https://github.com/dtbrand/arniya/commit/59346ede5c80f40fef312f81a262fb3ec9272fbe))
* **deploy:** add wrangler.toml for Cloudflare Pages deployment ([c270b43](https://github.com/dtbrand/arniya/commit/c270b430e796394e2001164d691025c57ce5243a))

## [Unreleased]

### Added
- Root documentation suite: `ARCHITECTURE.md`, `API.md`, `DATABASE.md`,
  `DEPLOYMENT.md`, `TESTING.md`, `CODE_OF_CONDUCT.md` and this changelog,
  all verified against the working tree (2026-09-13 audit).
- `docs/audits/2026-09-13-master-audit.md` — evidence-based master audit.

### Fixed
- (pending) Known issues logged in the 2026-09-13 master audit:
  `DTBrand\RateLimiter` namespace fatal on the auth API router;
  `api/developer.php` static calls to instance `AuditManager::log()`;
  undefined `$data` in the Cashfree webhook handler; stale README claims.

## [2.0.0] — 2026-09-07

First recorded release in `.release-please-manifest.json` (installer version `2.0.0`,
`.installed` marker). Highlights up to this release, from the commit ledger:

### Added
- **Admin suite sections 25–40:** customer role hubs, inventory ledger + export
  studio, coupons & discount rules, shipping admin, payment admin with webhook
  replay protection, content/marketing admin, reviews admin, notifications with
  DLQ retry, integrations with secret masking + diagnostics, reports & export
  studio, admin users/roles/permissions, enterprise audit log (15 domains,
  secret masking, JSON diffs), system admin (12 sub-pages), developer &
  webhook-queue suite, admin UI component library (24 canonical components),
  database integrity + price history audit ledger.
- **Security sections 34 & 49–61:** admin security matrix, auth hardening,
  rate limiting, credential defense, installer lockdown, CSRF protection,
  IDOR resolution, API security/headers/uploads suite, unauthenticated order
  details now 401 before any DB query.
- **Cart/checkout hardening:** coupon validation wired live in the cart drawer;
  cart, wishlist, checkout, payment idempotency and stock safety suites.
- **B2B portals:** WhatsApp inquiry deep links in wholesale/reseller/retailer,
  unified `dtAdminFetch` with CSRF safety, create-order action + export studio
  link, `Money` engine across admin.
- **Deployment:** dual-target FTP triple-sync (HarmitEthnic + JaiHanumanTex)
  with binary TYPE I; customer portal files registered in the sync list;
  `Database` unified with `config/database.php` fallback.

### Changed
- Replaced raw browser `alert()` dialogs with luxury toast notifications across
  admin modules, checkout, auth and reseller portals.
- Admin sidebar navigation overhaul + full admin files audit with CRUD wire-up.

## Earlier development (2026-08-14 → 2026-09-06)

Foundation phase — initial schema and migrations, storefront pages, four
channel portals, WhatsApp CRM hand-off, payment gateways (Razorpay, Cashfree,
UPI deep links, COD), courier webhooks (Delhivery, BlueDart, TCI), CI/CD
(CodeQL, Trivy, Scorecard, Release Please), Playwright e2e, and the
consolidation of legacy `Frontend/` routes into the single root tree via
canonical 301 redirects. Full history:
`git log --oneline` (1,229 commits).

[Unreleased]: https://github.com/dtbrand/arniya/compare/v2.0.0...HEAD
[2.0.0]: https://github.com/dtbrand/arniya/releases/tag/v2.0.0
