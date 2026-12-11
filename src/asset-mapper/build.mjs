import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join, relative, resolve, sep } from 'node:path';

const project = process.cwd();
const require = createRequire(join(project, 'package.json'));
const target = process.argv[2];
const { sources, minify, script } = JSON.parse(readFileSync(0, 'utf8'));

let esbuild;
try {
    esbuild = require('esbuild');
} catch {
    console.error('Install esbuild in the application with npm install --save-dev esbuild.');
    process.exit(1);
}

const toUrl = path => path.split(sep).join('/');

try {
    if (script !== undefined) {
        const { code } = await esbuild.transform(script, { minify: true, legalComments: 'inline' });
        process.stdout.write(code);
    } else {
        const { outputFiles } = await esbuild.build({
            stdin: {
                contents: sources.map(source => `@import ${JSON.stringify('./' + toUrl(relative(project, source)))};`).join('\n'),
                loader: 'css',
                resolveDir: project,
            },
            outfile: target,
            bundle: true,
            write: false,
            minify,
            legalComments: 'inline',
            logLevel: 'silent',
            plugins: [{
                name: 'jield-css-urls',
                setup(build) {
                    build.onResolve({ filter: /.*/ }, ({ kind, path, resolveDir }) => {
                        if (/^(?:[a-z][a-z\d+.-]*:|[/#])/i.test(path)) {
                            return { path, external: true };
                        }
                        if (kind === 'url-token') {
                            // Keep the URL relative to the bundle so AssetMapper can version the referenced file.
                            return { path: toUrl(relative(dirname(target), resolve(resolveDir, path))), external: true };
                        }
                    });
                },
            }],
        });
        process.stdout.write(outputFiles[0].text);
    }
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
