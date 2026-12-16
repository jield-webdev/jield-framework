# Changelog

## [Unreleased]

## [0.1.0-beta.1]

- Replaced the Assetic asset manager with Symfony AssetMapper and moved
  Bootstrap 5 to versioned asset URLs. See the [migration and deployment
  guide](src/asset-mapper/README.md).
- AssetMapper builds Bootstrap SCSS and ordered CSS and JavaScript bundles
  with optional minification during `asset-map:compile`.
- Jield Log uses `var/log/dev.log` with `APP_ENV=dev` and stderr with
  `APP_ENV=prod`. See the [logging guide](docs/logging.md).
- Replaced the legacy Solr expression API with an eDisMax query builder that
  supports phrases, required and excluded clauses, and named filters. See the
  [Solr migration guide](src/search/README.md#migration-instructions-for-coding-agents).

## [0.1.0-alpha.1]

The first Composer alpha packages the current `main` implementation. APIs and
configuration can change during the 0.x prerelease series.

- Modular application, MVC, form, authorization, API, search, Doctrine, Twig,
  Bootstrap, export, and PDF integrations.
- Compatibility coverage for the current Laminas and Doctrine dependency stack.
- Tag-based Composer versions and a checked release process toward 1.0.0.

This alpha uses development releases of several Laminas packages and Azure Blob
Storage, Twig 4 alpha, and a Laminas Stdlib compatibility alias. See the
[installation instructions](README.md) before adding it to another project.

## [0.1.0-alpha.2]

Fixed Mago issues and build in support for PHP 8.6

## [0.1.0-alpha.3]

Some improvements on the migration code

## [0.1.0-alpha.4]

Upgrade jield-webdev/azure-blob-storage to dev-feature/upgrade-to-php86
