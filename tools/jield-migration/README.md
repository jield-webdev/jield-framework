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

The script does not run Composer, rewrite the lock, clear caches or execute
application commands. It does not attempt API, service configuration, mail,
logging or business logic migrations. Review the report and diff before
continuing. Libraries using this alpha also need these stability settings and
the Stdlib alias in their final consuming application; Composer does not inherit
root settings from dependencies.

## Basic follow-up checks

After applying, use the report to address remaining dependency constraints:

```sh
composer validate --no-check-lock --no-plugins
composer update --dry-run --with-all-dependencies --no-scripts --no-plugins
```

Once dependencies resolve, run `composer update`, clear generated application
caches, and check the website and the **command list**, which exercises
container creation. Use the application's CLI entry point.

```sh
vendor/bin/laminas list --raw
```

`--help` alone is insufficient to establish that application commands boot.
Existing Doctrine-module executable wrappers are reported for adaptation to the
application CLI. Dynamic autoload expressions, configuration keys and service
IDs that are not class names require review. Existing test helpers may still
bring in the old Laminas packages. For Composer on PHP 8.6, see the [PHP 8.6
workflow](../../README.md#run-composer-in-docker).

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

When targeting a new release, review the explicit package and relocation rules
in `build-map.php`, regenerate against that release's checkout, and run the
regression suite:

```sh
php tools/jield-migration/build-map.php /path/to/jield-framework 0.1.0-alpha.2
php tools/jield-migration/test.php
```

Commit the regenerated `mapping.json` before tagging. The release command
verifies the map against the target version and the framework checkout.

`--map=/path/to/mapping.json` selects another reviewed release map. A different
version number alone does not establish compatibility with a new release.
