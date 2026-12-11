# AssetMapper in Jield

Jield integrates the Symfony AssetMapper component with Laminas CLI and the
Laminas view helper manager. Enable the module in a consuming application to
make the commands and helpers available. Jield uses the compiled output in
development and production.

## Enable the module

Add `Jield\AssetMapper` to the application's existing `modules` list in
`config/application.config.php`. If you use `Jield\Bootstrap5`, load
`Jield\AssetMapper` before it. Bootstrap 5 registers its own asset directory.

Run the commands below from the application root. The CLI must load the same
application configuration as the web entry point. For an MVC application, a
`config/container.php` with the following contents makes the Jield service
manager available to Laminas CLI. Keep your existing container file if it
already returns that service manager.

```php
<?php

require_once dirname(__DIR__) . '/vendor/jield/framework/autoload.php';

$config = require __DIR__ . '/application.config.php';
if (is_file(__DIR__ . '/development.config.php')) {
    $config = Laminas\Stdlib\ArrayUtils::merge($config, require __DIR__ . '/development.config.php');
}

$services = new Laminas\ServiceManager\ServiceManager();
$serviceConfig = new Jield\Mvc\Service\ServiceManagerConfig($config['service_manager'] ?? []);
$serviceConfig->configureServiceManager($services);
$services->setService('ApplicationConfig', $config);
$services->get('ModuleManager')->loadModules();

return $services;
```

Put app assets under `assets/`. For example, `assets/styles/app.css` has the
logical path `styles/app.css`. To add a directory, put this in an application
config file such as `config/autoload/asset-mapper.global.php`.

```php
<?php

return [
    'asset_mapper' => [
        'paths' => [
            'resources/branding' => 'branding',
        ],
    ],
];
```

The keys are source directories, relative to the Composer project root or
absolute. The values are logical path prefixes. An empty prefix maps files
directly. In this example, `resources/branding/logo.svg` becomes
`branding/logo.svg`. Use directories whose contents can be public and keep
logical paths unique. Use `excluded_patterns` for files to skip, as a list of PHP
regular expressions matched against filesystem paths.

## Collect assets and use them in templates

```sh
vendor/bin/laminas debug:asset-map
vendor/bin/laminas asset-map:compile
```

The compiler emits versioned files under `public/assets/` and writes the URL
manifest and optional import map metadata to `var/cache/asset-mapper/`. The
manifest maps logical paths to public URLs such as
`/assets/styles/app-Ab3cd_E.css`. Relative CSS imports and `url()` references
to mapped files resolve to their versioned names.

Use the logical path in a PHP view.

```php
<link rel="stylesheet" href="<?= $this->escapeHtmlAttr($this->asset('styles/app.css')) ?>">
```

In Jield Twig, the same helper is available through the enabled-by-default
view helper fallback.

```twig
<img src="{{ asset('branding/logo.svg') }}" alt="Company logo">
```

Use the web server or your existing URL helper for files already in `public/`.
Recompile after changing a mapped file. A missing manifest or an unknown
logical path raises an error. Use `debug:asset-map` to find the logical name.

## Build Bootstrap SCSS and bundles

Define your builds in `config/autoload/asset-mapper.global.php`. Each key is
the generated asset's logical path under `assets/`. The source paths and
optional Sass `import_paths` are relative to the application root or absolute.

```php
<?php

return [
    'asset_mapper' => [
        'build' => [
            'styles/app.css' => [
                'sources' => ['resources/styles/app.scss'],
                'minify' => true,
            ],
            'styles/components.css' => [
                'sources' => ['resources/styles/forms.css', 'resources/styles/tables.css'],
                'minify' => true,
            ],
            'scripts/site.js' => [
                'sources' => ['resources/scripts/setup.js', 'resources/scripts/forms.js'],
                'minify' => true,
            ],
        ],
    ],
];
```

Jield supplies the Composer-installed Bootstrap 5 SCSS directory as an import
path. Set your Bootstrap variables before the import in `resources/styles/app.scss`.

```scss
$primary: #654321;
@import "bootstrap";
```

A CSS output with a single `.scss` source uses `scssphp/scssphp`. Add any
extra Sass load directories with `import_paths`. Keep relative URLs in Sass
relative to the generated CSS file and put the referenced files in a mapped
directory. Use the Sass compiler's compressed output with `'minify' => true`.

CSS bundles and JavaScript minification use esbuild. Install Node.js on the
build machine and run `npm install --save-dev esbuild` in the application.
CSS bundles include the listed stylesheets and their local imports in one
file. AssetMapper can version their relative image and font URLs when
those files are in mapped directories. Classic JavaScript files are joined
in the listed order. Set `minify` to `true` to minify a JS or CSS bundle, or
give it a single source to minify one file. The default is `false`.

Run `vendor/bin/laminas asset-map:compile` to build and publish the outputs.
Keep the original build sources outside mapped directories if you only want
to publish the bundles. Ignore the generated files under `assets/` in Git
and delete a generated file when you remove its build entry.

```twig
<link rel="stylesheet" href="{{ asset('styles/app.css') }}">
<link rel="stylesheet" href="{{ asset('styles/components.css') }}">
<script defer src="{{ asset('scripts/site.js') }}"></script>
```

## Optional JavaScript import maps

For an ES module entry point, create `importmap.php` in the application root
and add the entry point file under `assets/`.

```php
<?php

return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
];
```

Render the generated tags once in the layout using `{{ importmap('app') }}`
in Twig or `<?= $this->importmap('app') ?>` in a PHP view. The entry point can
import multiple modules, which the browser fetches as separate files. Use
explicit extensions in relative imports, such as `./feature.js`. With esbuild
installed in the app, use the command below to produce one physical file
from ES modules before running AssetMapper.

```sh
npm exec -- esbuild resources/scripts/app.js --bundle --format=esm --minify --outfile=assets/scripts/app.js
```

Include that output with `<script type="module" src="{{ asset('scripts/app.js') }}"></script>`.

To add a third-party JavaScript dependency, run
`vendor/bin/laminas importmap:require package-name` and commit the updated
`importmap.php`. Deployments using remote packages should run
`vendor/bin/laminas importmap:install` after Composer install and before asset
compilation. Downloaded packages are stored in `assets/vendor/`.

## Serve and cache the compiled files

Set the web server document root to the application's `public/` directory.
Serve `/assets/` directly with the server's standard MIME types and return a
404 for a missing asset. For example, add this to the existing Nginx server
configuration.

```nginx
root /srv/my-app/current/public;

location ^~ /assets/ {
    try_files $uri =404;

    location ~ -[A-Za-z0-9_-]{7}\.[^/]+$ {
        add_header Cache-Control "public, max-age=31536000, immutable";
    }
}
```

Long-lived caching applies to filenames with a content hash. A content change
produces a new URL. Use the same rule on a CDN if one serves these files.

Compile in the new release directory before switching traffic. Deploy
`public/assets/` and `var/cache/asset-mapper/` together, and regenerate both
when rebuilding a release. Keep the metadata outside the web root and exclude
the generated directories from Git. If earlier HTML can still be served after
a release switch, keep the assets it references available until that HTML
expires. The compile command leaves previously written asset files in place
when rebuilding an existing release directory.

The `asset_mapper` configuration also accepts `project_dir` for an explicit
absolute app root, `public_dir` for another document root, and `metadata_dir`
for a private location outside the app's general cache cleanup. The optional
`public_prefix` changes the URL and the output subdirectory together. For
example, `/portal/assets/` emits files into `public/portal/assets/`. Apply
the same prefix in the web server.

## Migrate from Assetic

1. Replace `AssetManager` or `Jield\AssetManager` in the application's modules
   list with `Jield\AssetMapper`. Remove the old `asset_manager` configuration
   and replace `assetmanager:warmup` in deploy scripts with
   `vendor/bin/laminas asset-map:compile`.
2. Move resolver paths into `asset_mapper.paths`. For a single-file alias,
   place the file at the desired path inside a mapped directory. Replace old
   `asset()` calls and hardcoded paths with the logical names from
   `debug:asset-map`. Review direct uses of Assetic classes before removing a
   direct `assetic/framework` dependency from the application.
3. Move Sass filters, CSS collections and classic JavaScript collections to
   [asset builds](#build-bootstrap-scss-and-bundles). For ES modules, use an
   import map entry point or bundle the modules before compilation. Put external
   URLs directly in the template or fetch their files as part of the build.
4. Bootstrap form and layout helpers now emit the individual files they need.
   For custom templates that loaded Bootstrap 5 files by their old bundle
   paths, look up the new logical paths under `jield-bootstrap5/`. For example,
   the old `assets/js/jield-bootstrap5/sortable.js` is now
   `asset('jield-bootstrap5/sortable-js/Sortable.min.js')`.

[Symfony AssetMapper documentation](https://symfony.com/doc/current/frontend/asset_mapper.html)
