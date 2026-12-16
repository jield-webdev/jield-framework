# Jield migration: the mechanical first pass

This standalone tool runs on PHP 8.5 or newer. It migrates an existing Laminas
package or application to the version of `jield/framework` recorded in
`mapping.json`.
Get the tool before installing Jield by following the
[getting-started steps](../../README.md#migrate-an-existing-laminas-application).
If you copy the tool, keep `migrate.php` and `mapping.json` together.

## Run

Start from a Git checkout so you can review the resulting diff. From the target
project root, preview and then apply:

```sh
php /path/to/jield-framework/tools/jield-migration/migrate.php --dry-run
php /path/to/jield-framework/tools/jield-migration/migrate.php --apply --report=/tmp/jield-migration-report.json
```

The default is a dry run. `--report` must name a new file outside the project.
The JSON report lists changed files, removed requirements and remaining review
items. An error exits with status 1; review items alone do not indicate a failed
mechanical conversion. Repeating the migration produces no further changes.

From another working directory, pass the target project root explicitly.

```sh
php /path/to/jield-framework/tools/jield-migration/migrate.php --path=/path/to/package --dry-run
```

You can also run the same script under `vendor/jield/framework` if the installed
release includes it.

## What changes

1. Add the exact framework version from `mapping.json`. Remove direct requirements
   from both `require` and `require-dev` when the framework requires or bundles
   their implementation. Preserve other dependencies, PHP/extension requirements,
   autoloading and scripts. Framework development tools are not runtime
   dependencies of consumers, so their requirements are not removed. Set
   `minimum-stability: dev`, `prefer-stable: true` and the alpha's root-only
   `laminas/laminas-stdlib` inline alias. Remove the old component installer and
   its plugin permission; it discovers Laminas modules rather than Jield modules.
2. Convert verified namespaces and individual symbols in PHP, templates and
   configuration. Include moved MVC factories, selected View/Navigation classes,
   BjyAuthorize, Bootstrap5, Twig, Recaptcha, Cors and the other bundled modules.
   Keep components such as ServiceManager, Filter, InputFilter, Router and most
   Validators in their Laminas namespaces. Preserve imported short names when
   the destination class has a different basename. Handle aliases, ordinary
   grouped imports and escaped strings. Unknown destinations stay unchanged and
   appear in the report. Grouped imports with comments are reported for review.
   Bare module names in formats other than PHP/JSON are reported so their quoting
   can be reviewed before introducing namespace separators.
3. For standard MVC applications, change direct `__DIR__`-relative Composer
   bootstrap includes to the framework bootstrap. Create `config/container.php`
   if `config/application.config.php` exists and there is no container already.
   This gives Laminas CLI a Jield MVC container through its standard PSR-11
   discovery path. Preserve existing containers. Deduplicate literal module names
   when old BjyAuthorize and Jield Authorize entries converge.
4. Decode JSON and parse scanned PHP before writing anything. Refuse to overwrite
   a concurrently edited file. Then stop for manual or AI review.

PHP, PHTML, Twig, JSON, NEON, XML, YAML, their `.dist` variants and PHP executables
without extensions are scanned. Vendor directories (including nested vendors),
generated data/cache directories, node_modules, hidden directories, symlinks,
Composer lock files and the migration's own directory are excluded. Only the
target root's Composer manifest is migrated; run the tool separately for each
package. JSON objects, Composer indentation and line endings are preserved.

Review the report and diff before updating Composer. The Rector set below
handles PHP API calls. Review project-specific service configuration, mail,
logging and business logic separately. Libraries using this alpha also need
these stability settings and the Stdlib alias in their final consuming
application because Composer reads those settings from the root project.

## Basic follow-up checks

After applying, use the report to address remaining dependency constraints:

```sh
composer validate --no-check-lock --no-plugins
composer update --dry-run --with-all-dependencies --no-scripts --no-plugins
```

Once dependencies resolve, run `composer update` and apply the Rector pass
below. Clear generated application caches and check the website and the
**command list**, which exercises container creation. Use the application's CLI
entry point.

```sh
vendor/bin/laminas list --raw
```

`--help` alone is insufficient to establish that application commands boot.
Existing Doctrine-module executable wrappers are reported for adaptation to the
application CLI. Dynamic autoload expressions, configuration keys and service
IDs that are not class names require review. Existing test helpers may still
bring in the old Laminas packages. For Composer on PHP 8.6, see the [PHP 8.6
workflow](../../README.md#run-composer-in-docker).

## Migrate PHP API calls with Rector

Run this pass from the application's root after the namespace migration and
Composer update. Install Rector as a development dependency if needed. Point
`jield_rector` to the set in your framework checkout, or use the copy under
`vendor/jield/framework` once your installed release includes it.

```sh
composer require --dev 'rector/rector:^2.9.2'
jield_rector=vendor/jield/framework/tools/jield-migration/rector.php
vendor/bin/rector process module --config "$jield_rector" --dry-run
vendor/bin/rector process module --config "$jield_rector"
```

Replace `module` with your application source paths. You can pass multiple
paths, for example `module config test`. Review the diff before applying.

- Twig and PHP renderer `render()` calls use `templateNameOrModel:` and
  `variables:`. Template names, variable values and argument order are preserved.
- Older Doctrine ORM `contains()`, `persist()`, `remove()`, `detach()` and
  `refresh()` calls use `object:` in place of `entity:`.
- Calls to `setRequired()` on a Laminas input are checked against
  `MutableInputInterface`. For chained lookups, intermediate nodes are checked
  against `InputFilterInterface`.
- On a Laminas paginator object, standalone calls to
  `setDefaultItemCountPerPage()` become `setItemCountPerPage()`. Calls to
  `getDefaultItemCountPerPage()` become `getItemCountPerPage()`. A direct
  `ceil()` argument to `setPageRange()` gets an `int` cast.
- The nested Doctrine paginator with `fetchJoinCollection: false`, an `all`
  page option and a calculated full page range becomes
  `DoctrinePagination::paginate(query: $query, page: $page)`. This uses the
  helper's default of 25 items for both 25- and 30-item legacy lists.
  Existing page lookups are preserved. If `$page` is undefined in an instance
  method, the rule reads it from `$this->params('page')`.

Rector needs to infer the receiver type from a declaration, PHPDoc or the
surrounding code. For named arguments, add any application-specific receiver
types to the map. Review calls on a class name such as
`Paginator::setDefaultItemCountPerPage()` manually since the old default was
shared by multiple instances. Check that the page number passed to
`setCurrentPageNumber()` is an integer, including when the request uses `all`.

### Add an argument rename

For a shared conversion, add the receiver class, method and `old => new`
argument name to [`rector/named-arguments.php`](rector/named-arguments.php).
For a project-specific conversion, create `rector-jield.php` in the application
and use it with `--config`. Use your framework checkout path in `withSets()`
if you loaded the base set from there.

```php
<?php

use App\Report\Renderer;
use Jield\Migration\Rector\RenameNamedArgumentsRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withSets([__DIR__ . '/vendor/jield/framework/tools/jield-migration/rector.php'])
    ->withConfiguredRule(RenameNamedArgumentsRector::class, [
        [
            'types' => [Renderer::class],
            'methods' => ['render' => ['context' => 'variables']],
        ],
    ]);
```

For changes to the structure of a call, add a Rector rule and register it in
the set, following [`UpgradePaginatorRector`](rector/UpgradePaginatorRector.php).

## Migrate Laminas Mail and MIME

The main Rector set includes the Symfony Mailer and Mime conversion. To preview
only the mail rule from an application root, run

~~~sh
migration=~/Developer/jield-framework/tools/jield-migration
vendor/bin/rector process module --config "$migration/mail-rector.php" --dry-run
~~~

Use `vendor/jield/framework/tools/jield-migration` for an installed copy.
Remove `--dry-run` to apply. The rule resolves aliases even after Composer has
removed Laminas Mail and MIME. It handles the following class method patterns.

- Address factories, filtered display names and helpers that collect
  `toAddress()` results in an `AddressList`.
- Local message builders with a literal plain body or the Jield multipart
  alternative/related structure. Symfony builds the boundaries, encodes the
  plain and HTML bodies and adds the original attachment and calendar loops.
  The legacy `TEXT` prefix on `textPart` is removed.
- Base64 attachment factories with a filename, content type and attachment
  or inline disposition. Mailjet attachment objects can fall back to decoding
  `base64Content` when `rawContent` is null.
- Default sendmail and the SMTP options block populated from the mailer's
  hostname, port, SSL, username and password getters. `ssl` and `smtps` use
  implicit TLS. `tls` and `starttls` require STARTTLS. Blank settings use
  implicit TLS on port 465 and allow automatic STARTTLS elsewhere. Review
  other encryption values before deployment. Only the final SMTP 250 reply
  is copied to the event, since the transcript can contain credentials.

For applications sharing the `Mailing` module's queued attachment model, use
this opt-in set. It includes the above rule and requires the entity methods
`Mailing\Entity\Attachment::isInline()` and `setInline()`. Run it over the
whole module so the value object, builders, Mailjet, SendGrid and Graph code
change together.

~~~sh
vendor/bin/rector process module/mailing/src --config "$migration/mail-with-queue-rector.php" --dry-run
~~~

Check the diff for all producers and consumers of attachments before applying.
The queue rule recognizes the specific `Mailing` class names and method
bodies. It preserves the inline flag and handles both strings and Doctrine
blob streams. It makes no database changes.

Review remaining `Laminas\Mail` and `Laminas\Mime` references, especially
custom headers, transports, grouped imports, external callers of address-list
helpers and different MIME layouts. The rules skip unrecognized patterns.
Review delivery configuration and test with a local SMTP sink before enabling
delivery. The Composer pass and the Rector pass are separate.

## Migrate Laminas View asset helpers

The main Rector set includes the PHP rule for `HeadLink`, `HeadScript` and
`InlineScript`. To run only this rule, use the separate set from the framework
checkout or its installed copy. This set scans `.php` and `.phtml`.

~~~sh
jield_migration=vendor/jield/framework/tools/jield-migration
vendor/bin/rector process module --config "$jield_migration/view-helpers-rector.php" --dry-run
php "$jield_migration/migrate-view-helpers-twig.php" --dry-run module
~~~

Apply the PHP changes by rerunning Rector without `--dry-run`. Apply the Twig
changes by replacing `--dry-run` with `--apply`. The Twig pass accepts files or
directories and prints the locations of calls that need manual review.

- Stylesheet media and link attributes move into an attribute array in PHP or
  a map in Twig. Legacy alternate, previous and next links use the corresponding
  `append()`, `prepend()` or `set()` method. For example,
  `headLink().appendStylesheet('/print.css', 'print')` becomes
  `headLink().appendStylesheet('/print.css', {'media': 'print'})`.
- Script MIME types move into the attribute array or map alongside attributes
  such as `integrity`, `crossorigin`, and `nonce`. PHP script capture placement
  uses the Laminas `Position` enum. Direct helper calls with an explicit
  placement become calls to the matching append, prepend or set method.
- One-argument stylesheet and script calls already work with v3 and stay as
  written. For a stylesheet that relied on v2's default `screen` media value,
  specify `media: 'screen'` in the attributes explicitly.
- Review IE conditional comments and indexed operations by hand. Laminas View
  v3 removed these features. The PHP rule relies on known renderer/helper types
  or `$this` in a `.phtml` template. Rector may skip a file that starts with
  `<?=`; use a long PHP opening tag at the start of those files. In Twig,
  review dynamic placement, ambiguous second arguments, and custom attribute
  expressions flagged by the command. For script capture in Twig, use a
  `{% set %}` capture block and pass the result to `appendScript()` or the
  corresponding prepend or set method.

See the [Laminas View v3 migration guide](https://docs.laminas.dev/laminas-view/v3/migration/v2-to-v3/).

## Migrate Solr searches

Use the separate search set to preview conversions on one service at a time.

~~~sh
vendor/bin/rector process path/to/SearchService.php \
    --config vendor/jield/framework/tools/jield-migration/search-rector.php --dry-run
~~~

The rule recognizes local legacy builders that write to a single select query.
It converts browse queries, literal field and boost lists, and named filters
with numeric or boolean values, array groups, explicit AND/OR groups, or
default date ranges. Review the diff before applying. The rule skips the
method if some uses of its legacy builder need manual conversion, such as raw
syntax, tagged filter options, or custom date timezones.

Text queries use any-word matching and keep explicit field boosts and the old
default boost for sort fields. Array groups become any-of filters, and date
ranges use the new builder's UTC conversion. Check these choices, empty list
behavior, and indexed field analyzers against your application before applying.

To give searches their own select queries, load the search set in an
application Rector config and opt in by service and method.

~~~php
<?php

use App\Search\ProjectSearch;
use Jield\Migration\Rector\IsolateSolrQueryRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withSets([__DIR__ . '/vendor/jield/framework/tools/jield-migration/search-rector.php'])
    ->withConfiguredRule(IsolateSolrQueryRector::class, [
        ProjectSearch::class => [
            'prepare' => ['setSearch'],
            'execute' => ['findRecentProjects'],
            'extend' => ['setPublicSearch' => 'setSearch'],
        ],
    ])
    ->withImportNames();
~~~

- **Prepare** starts a fresh query and resets the facet set and facet metadata
  so callers using the existing form and paginator APIs see the prepared query.
- **Execute** uses a fresh local query for a standalone lookup.
- **Extend** reuses the query of a named method called earlier in the search.

## Validation on the ITEA application

The working website returned HTTP 200 and the CLI listed application commands
before migration. A separate copy was used for application-size conversion;
the running checkout and its dependencies were left unchanged.

- The preview changes 1,566 files and reports remaining manual work.
- PHP compiler lint passes for the migrated PHP files; a repeat run changes zero
  files. The standalone regression suite covers dependency cleanup, imports,
  escaping, JSON, bootstrap paths, exclusions, preflight failures and reruns.
- Docker Composer validation passes, with expected stale-lock warnings.
- Docker Composer's update dry run stops on `laminas/laminas-developer-tools ^2.11`
  and `iteaoffice/testing ^5.1` (through `laminas/laminas-test ^4.12`), whose
  available versions reject PHP 8.5. These packages are retained and reported for
  separate migration. The migrated application has not been boot-validated.

## Maintain the map

The map is generated from the checkout for the target release. It includes
Composer runtime requirements and exported symbols, so it can operate offline.
It only converts to destinations actually present in that release. The
migration stops when the application already requires a different framework
version.

The release command regenerates and commits the map for the target version.
Review changes to the package and relocation rules in `build-map.php` with
the regression suite. To generate a map from a specific framework checkout,
pass the checkout and its version.

```sh
php tools/jield-migration/build-map.php /path/to/jield-framework VERSION
php tools/jield-migration/test.php
```

`--map=/path/to/mapping.json` selects another reviewed release map. A different
version number alone does not establish compatibility with a new release.
