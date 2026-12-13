import { defineConfig } from 'vite';
import { fileURLToPath } from 'node:url';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import babel from '@rolldown/plugin-babel';

// Order matters: Vite's alias uses the first string-prefix match and never
// falls through to a later entry when the file is missing. `@/pages` is listed
// first so pages resolve before the app folder catches the prefix.
// `find` must NOT end in "/" - the resolver appends it when matching.
const alias = [
    {
        find: '@/pages',
        replacement: fileURLToPath(new URL('./resources/js/Pages/', import.meta.url)),
    },
    {
        find: '@/layouts',
        replacement: fileURLToPath(new URL('./resources/js/Layouts/', import.meta.url)),
    },
    { find: '@', replacement: fileURLToPath(new URL('./resources/js/', import.meta.url)) },
];

/*
 * A `NODE_ENV=development` left in the shell or an env file makes `vite build`
 * ship React's development runtime. A production build is always production.
 */
const forceProductionBuild = (command, mode) => {
    if (command === 'build' && mode === 'production') {
        process.env.NODE_ENV = 'production';
        delete process.env.VITE_USER_NODE_ENV;
    }
};

export default defineConfig(({ command, mode }) => {
    forceProductionBuild(command, mode);

    return {
        // Laravel serves `public/` itself. Vite only needs to serve it in dev so
        // CSS `url('/img/...')` masks and the shield texture resolve on the Vite
        // origin; laravel-vite-plugin disables publicDir by default, which made
        // those images 404 in dev while the production build worked. On build it
        // stays off so `public/` is never copied into the build directory.
        publicDir: command === 'serve' ? 'public' : false,
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.tsx'],
                refresh: true,
            }),
            react(),
            // plugin-react v6 has no Babel of its own: the React Compiler runs as
            // a separate pass. A `babel` option on `react()` is silently ignored.
            babel({ presets: [reactCompilerPreset()] }),
            tailwindcss(),
        ],
        resolve: {
            alias,
        },
        build: {
            // Production bundles ship no source maps: they would expose the
            // original TSX to anyone with the asset URL (OWASP A02/A05 policy).
            sourcemap: false,
            /*
             * `BrandMarkScene` is a ~919 kB chunk on purpose: three.js + drei for
             * the shield's water moment. It is `lazy()`-loaded and gated by an
             * IntersectionObserver on the marketing page, so it reaches neither the
             * app shell nor a signed-in route. Raising the limit keeps the one
             * expected warning from training people to ignore build output; a new
             * chunk above 1 MB is still reported.
             */
            chunkSizeWarningLimit: 1000,
            rolldownOptions: {
                treeshake: {
                    /*
                     * The kit barrels only re-export. Without this, importing one
                     * field loads every field and its libraries (the phone number
                     * metadata reached screens with no phone field).
                     * `Components/barrels.test.ts` keeps them re-export only: a
                     * side effect written into one would be dropped from the build.
                     */
                    moduleSideEffects: [
                        {
                            test: /[\\/]resources[\\/]js[\\/]Components[\\/](Forms|DataTable)[\\/]index\.ts$/,
                            sideEffects: false,
                        },
                    ],
                },
            },
        },
        server: {
            // Bind IPv4 explicitly. Vite otherwise writes `http://[::1]:5173`
            // into public/hot on Windows, and a CSP host-source cannot express an
            // IPv6 literal — the dev page loses its stylesheet and fonts while
            // the built assets keep working.
            host: '127.0.0.1',
            // The CSP allowlist in SecurityHeaders is origin-scoped. Silently
            // moving to 5174/5175 leaves the font manifest and the policy on
            // different ports, so fail loudly instead of shipping a font-less page.
            port: 5173,
            strictPort: true,
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});
