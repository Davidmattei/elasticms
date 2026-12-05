# EMS Table bundle — roadmap

## Context
Datatables in admin run on jQuery + DataTables.net (`EMS/admin-ui-bundle/assets/src/core/plugins/datatable.js`). Their PHP model is tied to core-bundle (`EMS/core-bundle/src/Form/Data/*Table*`, `EMS/core-bundle/src/Core/DataTable/*`, `EMS/core-bundle/src/Helper/DataTableRequest.php`). Goal: a new, independent table bundle with its own vanilla JS implementation. We first try it out in admin **alongside** the current implementation, and only in a later phase migrate and remove the old code. Later the bundle must also be usable in elasticms-web and in standalone Symfony projects.

Principles:
- Composer and npm are separate: the bundle contains only PHP and Twig, the JS is its own npm package (no `file:vendor/...`).
- No dependency on core-bundle or common-bundle. Core-bundle becomes a consumer later, through adapters.
- Everything must be configurable from Twig (columns, data, and later a source such as a query).
- v1 = plain array data.

---

## Phase 0 — Skeleton (no functionality)
1. Create `EMS/table-bundle/` (PHP + Twig only, no `assets/`, `package.json` or `public/`).

   Target structure:
   ```
   EMS/table-bundle/
   ├── composer.json
   ├── LICENSE              (copy of EMS/form-bundle/LICENSE, LGPL-3.0)
   ├── README.md
   ├── config/services.php
   ├── src/EMSTableBundle.php
   ├── templates/.gitkeep
   ├── translations/.gitkeep
   └── tests/Unit/EMSTableBundleTest.php
   ```

   - **`composer.json`**, same shape as `EMS/form-bundle/composer.json` (name, description, `type`, keywords, license, authors, `config.lock: false`, `sort-packages`):
     ```json
     {
         "name": "elasticms/table-bundle",
         "description": "Configurable tables for Symfony and Twig",
         "type": "symfony-bundle",
         "keywords": ["elasticms", "table", "datatable"],
         "license": "LGPL-3.0-or-later",
         "authors": [{"name": "EMS Community", "homepage": "https://github.com/ems-project/elasticms/contributors"}],
         "require": {
             "php": "^8.5",
             "symfony/config": "7.4.*",
             "symfony/dependency-injection": "7.4.*",
             "symfony/http-kernel": "7.4.*",
             "symfony/options-resolver": "7.4.*",
             "symfony/twig-bundle": "7.4.*",
             "twig/twig": "^3.8"
         },
         "autoload": {"psr-4": {"EMS\\TableBundle\\": "src/"}},
         "config": {"lock": false, "sort-packages": true}
     }
     ```
     - No `elasticms/*` requires (principle: independent of core/common/helpers). So no `EMS\Helpers\Standard\Json` either; use `\json_encode(..., JSON_THROW_ON_ERROR)` directly in the bundle.
     - Versions must match the root `composer.json` (`monorepo-validate` checks this). All of the above are already in the root, so nothing new is needed there apart from step 3.
     - No `autoload-dev`: test autoloading is in the root `composer.json` (step 3), like the other packages.
   - **`src/EMSTableBundle.php`**, modern `AbstractBundle` style (like `EMS/admin-ui-bundle/src/EMSAdminUIBundle.php`, no `DependencyInjection/` folder):
     ```php
     <?php

     declare(strict_types=1);

     namespace EMS\TableBundle;

     use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
     use Symfony\Component\DependencyInjection\ContainerBuilder;
     use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
     use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

     final class EMSTableBundle extends AbstractBundle
     {
         protected string $extensionAlias = 'ems_table';

         #[\Override]
         public function configure(DefinitionConfigurator $definition): void
         {
             $definition->rootNode()->children()->end();
         }

         /** @param array<string, mixed> $config */
         #[\Override]
         public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
         {
             $container->import('../config/services.php');
         }
     }
     ```
     - Config root `ems_table:` is empty in phase 0; phase 4 adds `dbal.connections` here.
     - `getPath()` is not overridden: `AbstractBundle` already returns the bundle root (parent of `src/`), so `templates/` gives the `@EMSTable` namespace and `translations/` is picked up automatically.
   - **`config/services.php`**: empty configurator with `defaults()->private()->autowire(false)`, same style as `EMS/admin-ui-bundle/config/services.php`. Service ids get the prefix `ems_table.`.
   - **`templates/`** and **`translations/`**: only a `.gitkeep`; the content comes in phase 1.
   - **`README.md`**: short, same format as `EMS/form-bundle/README.md` (title, one line of description, links to docs/issues/monorepo).
   - **`tests/Unit/EMSTableBundleTest.php`** (namespace `EMS\TableBundle\Tests\Unit`): smoke test that builds a `ContainerBuilder`, registers the bundle extension, loads an empty `ems_table` config and compiles. This makes sure phpunit has something to run in phase 0 and catches DI mistakes early.
   - Check after this step: `php -l` on the new PHP files; `composer validate EMS/table-bundle/composer.json` (the rest of the checks only work after steps 3–5).
2. Create `packages/table/` (npm packages live under `packages/`, Composer packages under `EMS/`): `package.json` (`@elasticms/table`, `"type": "module"`, `exports` → `src/index.js` + `src/table.css`). Not published yet.
3. Root `composer.json`: psr-4 `EMS\\TableBundle\\` + `EMS\\TableBundle\\Tests\\`, `replace` entry. Monorepo-builder picks up `EMS/*` automatically (`config/monorepo-builder.php`).
4. Add paths to `config/phpstan.neon.dist`, `config/phpunit.xml.dist` and `config/php-cs-fixer.php` (like the other EMS packages).
5. `elasticms-admin/config/bundles.php`: `EMS\TableBundle\EMSTableBundle::class => ['all' => true]`.
6. Check: `composer monorepo-validate`, `composer phpstan`.

## Phase 1 — PHP v1: array table via Twig
Namespace `EMS\TableBundle\`:
1. **Model**
   - `Table\TableConfig`: built from an array via `OptionsResolver` (`id`, `columns`, `data`, `pageSize`, `searchable`, `selectable`, `sort`, `labels`, `attr`).
   - `Table\Column`: `key`, `label`, `sortable`, `searchable`, `template` (Twig block or template), `format` (e.g. `date`, `bool`, `bytes`; extensible later via `ColumnFormatterInterface` with a DI tag).
2. **Data**
   - `DataSource\DataSourceInterface`: `count(TableQuery): int`, `rows(TableQuery): iterable`.
   - `DataSource\ArrayDataSource`: search/sort/paging in PHP (take the idea from `EMS/core-bundle/src/Core/DataTable/ArrayDataSource.php`, don't reuse the class).
   - `Query\TableQuery`: value object (`page`, `size`, `sort`, `direction`, `search`).
   - `config.source` is already reserved (`{type: 'array'}` by default), so `dbal`/`elasticsearch` can be added later without a BC break.
3. **Rendering**
   - `Twig\TableExtension` → `ems_table(config)` and possibly `ems_table_payload(config)` for custom markup.
   - `templates/table.html.twig`: semantic `<table>`, first page rendered server-side (works without JS), payload in `data-ems-table='{json}'` with `"v": 1`.
   - Bootstrap 5 classes by default (admin-ui and the demo use BS5); classes can be overridden via `attr`.
   - Translations in `translations/emstable+intl-icu.*` (en, fr, nl, de).
4. **Tests** (`EMS/table-bundle/tests/`, namespace `EMS\TableBundle\Tests\`): config resolving, ArrayDataSource (sort/search/paging), Twig render snapshot.

**As built** (additions and decisions made during implementation):
- Extra table options: `pageSizes` (default `[10, 25, 50, 100]`, `pageSize` is always added), `rowId` (column key used as row id for selection, default the row index). `sort` is `{key, direction}`, and `key` must be a sortable column. `source` only accepts `{type: 'array'}`.
- Extra column options: `dateFormat` (PHP date format), `block` (render one block of `template`, e.g. `{template: _self, block: 'name_cell'}`), `class` (on `th` and `td`). Columns may also be a plain string (`'name'`). The label defaults to the humanized key. The formats are `date`, `datetime`, `bool` and `bytes`.
- `ColumnFormatterInterface` is not built yet. The formats are a closed enum (`Table\ColumnFormat`), so it can be added later without a BC break.
- Sorting: strings are compared naturally and case-insensitively (`strnatcasecmp`), dates as timestamps, `null` last when ascending, and ties keep their original order. Search is case-insensitive on the formatted text of the searchable columns (bool columns are not searched). The JS in phase 2 must match these rules.
- Payload `v: 1`: `columns`, `rows[{id, cells (html), sort, search}]` (all rows, in their original order), `pageSize(s)`, `searchable`, `selectable`, `sort`, `labels`. The labels keep `{from}`, `{to}`, `{total}` and `{max}` as placeholders, which the server and the JS fill in.
- `Render\TableRenderer` builds the view and the payload, so the phase 4 controller can reuse it. `Twig\TableExtension` uses `#[AsTwigFunction]`.
- Template: the toolbar (search, page size) and pagination are rendered with `hidden`, and the JS shows them. Without JS you get the table, the first page and the info text.
- Translations come from the optional `translator`, with English defaults in `TableRenderer::DEFAULT_LABELS` when there is none. `labels` overrides them per table. The bundle requires `symfony/translation-contracts`, not `symfony/translation`.
- `@EMSTableBundle` has been added to `lint-twig-bundles`.

Twig usage:
```twig
{{ ems_table({
    id: 'demo-users',
    columns: [
        {key: 'name', label: 'Name', sortable: true},
        {key: 'created', label: 'Created', format: 'date', sortable: true},
    ],
    data: rows,
    pageSize: 25,
}) }}
```

## Phase 2 — JS v1: `@elasticms/table`
In `packages/table/src/`:
1. `index.js`: `initTables(root = document)` finds `[data-ems-table]` and creates an `EmsTable` per element. It is idempotent, so it can safely run again after ajax or modal loads.
2. `EmsTable`: client-side sort, search (debounced), paging, page size and selection checkboxes; reads the payload and checks `v`.
3. Events on the element: `ems-table:draw`, `ems-table:selection` (`detail.selection`), plus a public API `element.emsTable`. No `window` globals.
4. `table.css`: minimal styling on top of Bootstrap (sort icons, optional sticky header).
5. Tests: vitest + jsdom (sort/search/paging/events).

Integration in admin, alongside the existing code:
- `EMS/admin-ui-bundle/assets/package.json`: dependency `@elasticms/table` from the npm registry (see "npm release flow" below). In the monorepo, Vite uses the source in `packages/table` instead.
- `EMS/admin-ui-bundle/assets/src/core/core.js`: register a new plugin `plugins/emsTable.js` next to `new Datatable()`. It uses a different data attribute (`data-ems-table` vs `data-datatable`), so there is no conflict.
- Also call `initTables(element)` after `Core.load(element)` (for modals and ajax content).
- Verify via the Vite dev server, not via `npm run build`.

**As built:**
- `packages/table/src/`: `index.js` (`initTables`, which also accepts the table element itself as root), `EmsTable.js`, `compare.js` (sort/search/pagination helpers), `table.css` (sort arrows via `aria-sort`, optional `.ems-table-sticky` on the table).
- API on `element.emsTable`: `state`, `selection`, `rows`, `goTo()`, `setPageSize()`, `search()`, `sort(key, direction?)`, `select(ids, selected)`, `clearSelection()`, `draw()`, `destroy()`. Events (bubbling): `ems-table:draw` (`detail: {table, page, size, sort, direction, search, total, pageCount}`) and `ems-table:selection` (`detail: {table, selection}`).
- On init the server-rendered rows are kept (same DOM nodes), so other admin plugins that already bound to them keep working. The body is only rendered when the `tbody` is empty (custom markup via `ems_table_payload`).
- "Select all" selects the rows of the current page. The selection persists across pages, searches and sorts.
- String sorting uses `Intl.Collator` (`numeric`, `sensitivity: 'base'`), the JS equivalent of `strnatcasecmp`. Edge cases (accents, punctuation) can differ slightly from PHP.
- Tests: vitest + jsdom (`npm test` in `packages/table`). `EmsTable.test.js` uses the PHP snapshot `EMS/table-bundle/tests/Resources/snapshots/table.html` as its fixture, so the Twig markup and the JS are tested as one contract.
- Admin-ui: no `file:` dependency, because the Docker build runs `npm install` inside the bundle, where `packages/` does not exist. `vite.config.ts` aliases `@elasticms/table` (and `@elasticms/table/table.css`) to `../../../packages/table/src` when that folder exists, so development in the monorepo always uses the monorepo source. Outside the monorepo (`vendor/`, split repo, Docker build) the alias is off and `node_modules/@elasticms/table` from npm is used. `EMS_TABLE_FROM_NPM=1` forces the npm version locally, to test the release situation. Plugin `src/core/plugins/emsTable.js` runs `Core.load(tbody)` after each draw, like `datatable.js`. `vite.config.ts` gets `server.fs.allow` for `../../../packages`. The `RUN_ADMIN_UI_NPM` Docker command in the `Makefile` now mounts the repo root (workdir `EMS/admin-ui-bundle/assets`), so `packages/` is reachable inside the container.

## Phase 3 — Try it out in admin (alongside the old implementation)
1. Demo dashboard `demo/skeleton/template_ems/dashboard/table_demo.twig` with an array table (e.g. from `emsco_search` results → `|map` to rows), so everything can be tested from Twig without touching core code.
2. Demo config: register the dashboard in `demo/configs/admin/dashboard` (like the existing dashboards).
3. One simple core page as a trial, behind a feature flag or a second route, e.g. the wysiwyg styles set list (`WysiwygStylesSetDataTableType`): same data via `ems_table`, the old page stays.
4. Feedback round: adjust the config/column API before phase 4. This is the moment to break things without BC concerns.

**As built:**
- No demo dashboard yet (decided to keep the demo untouched for now); steps 1–2 are postponed.
- Core trial page: dedicated `Controller\Admin\TableDemoController` (single `__invoke`, no dependencies), route `emsco_admin_table_demo` (`GET /admin/table-demo/`, `Routes::ADMIN_TABLE_DEMO`, `ROLE_ADMIN` via the `^/admin` access control), not linked from the menu. No existing core page is touched.
- Test data is generated in the controller with a seeded `Random\Randomizer` (same rows on every request). Three tables:
  - *Users*: 320 rows, every format (`bool`, `date`, `datetime`, `bytes`), floats, arrays, `null` values, accents and mixed case, HTML that must be escaped, selection, default sort `created desc`, `ems-table-sticky`, and custom cells via blocks (`cell_email`, `cell_status`, `cell_tags`).
  - *Sort edge cases*: natural sort (`item 2` / `item 10`), accents (`élan` / `Elan`), negative and float numbers, `null`, empty string and an invalid date; no search and a single page size, so the toolbar is hidden.
  - *Empty table*: empty state with selection on.
- Template `page/table_demo.html.twig` (admin-ui bootstrap5 + legacy `@EMSCore`): one card per table, sets `template: _self` on columns that define a `block`, and shows the selected ids per table via `ems-table:selection` (bootstrap5 only).
- `elasticms/core-bundle` now requires `elasticms/table-bundle` (`7.x-dev`); admin registers the bundle and core templates call `ems_table`. Outside the monorepo this only resolves once the split repo exists (phase 7.5).

**Feedback candidates** (for step 4, decide before phase 4):
- Table-level `template` default, so columns only set `block` (now solved in the page template with a `|map`).
- Accept `TranslatableInterface` for column labels and `labels`; now every controller has to call `->trans()` itself.
- Payload size: the whole dataset is in `data-ems-table` (≈350 KB HTML for 320 rows); the threshold for server mode (phase 4) is worth deciding.
- Row actions would be a cell block per page; a generic `actions` option is phase 6.2, but the shape could be decided now.
- Selection has no consumer in core yet (no mass actions), only the demo page shows the selected ids.
- Dates use the PHP default timezone; `datetime` cells may need a `timezone` option or the user's timezone in admin.

## Phase 4 — Server-side mode and sources
1. `Controller\TableDataController` + route `ems_table_data` (JSON `{total, rows}`), own protocol `TableRequest` (`page,size,sort,dir,q`). No DataTables.net protocol.
2. Store the config server-side (cache) and address it via a signed hash (idea from `DatatableService::generateDatatableFromHash`, `EMS/core-bundle/src/Service/DatatableService.php`). The client never sends the config or query.
3. `DataSourceFactoryInterface` + DI tag. Source types: `array` (phase 1) and `dbal` (Doctrine DBAL). `dbal` is opt-in per connection in the bundle config, because Twig templates in web are content.
4. JS: `mode: 'server'` → fetch with `AbortController`, loading state.

## Phase 5 — Export
1. `Export\ExporterInterface`; native CSV (streamed response).
2. XLSX via optional `phpoffice/phpspreadsheet` (`suggest`), not via common-bundle.
3. Export buttons in the Twig template and an `ems_table_export` route.

## Phase 6 — Migrate admin
1. Adapters in core-bundle: `ElasticaDataSource` (via `ElasticaService`), an entity service datasource (via `EntityServiceInterface`), and core columns (user, revision, roles, translation, data-links) as column formatters.
2. Move table actions (row/toolbar/mass) into the bundle with a generic API; core provides the EMS-specific actions.
3. Convert the `*DataTableType` classes (~45 in `EMS/core-bundle/src/DataTable/Type/`) one by one, a group per PR, with `composer phpunit-admin` as a safety net.
4. Make the Twig functions `emsco_datatable*` (`EMS/core-bundle/src/Twig/DatatableExtension.php`) delegate to the new bundle and mark them as deprecated. Convert the demo templates (`demo/skeleton/template_ems/view/*.twig`, `dashboard/*.twig`).

## Phase 7 — Clean up and broaden
1. Remove the old code: `plugins/datatable.js`, `EMS/core-bundle/assets/js/module/datatables.js`, `datatables.net*` from both `package.json` files, `DataTableRequest`, `Form/Data/*Table*`, `Core/DataTable/*`.
2. Upgrade notes in `docs/src` + `CHANGELOG-7.x.md` (BC break → agree on the target major/minor).
3. Register the bundle in `elasticms-web`; demo web page with a table.
4. npm publish step in `build/release` for `@elasticms/table` (see "npm release flow", it must exist before the first release that contains the admin plugin).
5. Register `elasticms/table-bundle` for release: split repo in `.github/subtree-splitter-config.json`, `build/src/Release/Config.php` (`PACKAGES` + `COMPOSER_PACKAGES`), label in `.github/autolabeler.yml`.

---

## npm release flow (`@elasticms/table`)
Needed before the first admin release that includes `plugins/emsTable.js`. Until then, `npm install` in the bundle has nothing to install and only the monorepo works.

1. **First publish (manual)**: `cd packages/table && npm version <version> --no-git-tag-version && npm publish` (`publishConfig.access` is already `public`). For a pre-release, add `--tag next`.
2. **Add the dependency**: `npm install --save-exact --ignore-scripts @elasticms/table@<version>` in `EMS/admin-ui-bundle/assets` (this updates `package.json` and `package-lock.json`). In the monorepo, the Vite alias keeps using `packages/table`.
3. **Per release, in `build/release`** (before the split repos are tagged):
   - set `packages/table/package.json` `version` to the release tag and run `npm publish` (pre-releases with `--tag next`);
   - set the admin-ui dependency to that exact version, run `npm install --package-lock-only --ignore-scripts` and commit both files with the release;
   - order: publish → bump admin-ui → tag, so that the Docker build of the tagged admin-ui-bundle always finds the version on npm.
4. In the repo, `packages/table/package.json` keeps the `0.0.0` placeholder (or the last released version); the release script is the only place where the version is set.

---

## Verification (per phase)
- PHP: `php vendor/bin/phpunit -c config/phpunit.xml.dist EMS/table-bundle/tests`, `composer phpstan`, `composer phpcs`, `composer monorepo-validate`.
- JS: `npm test` in `packages/table`.
