# Bundled fonts

`vite-cache/` holds the Inter and Kantumruy Pro (Khmer) fonts configured in `vite.config.js`, exactly as
`laravel-vite-plugin` downloads them from fonts.bunny.net. The file names are the plugin's cache keys.

The Docker build copies this folder into `node_modules/.cache/laravel-vite-plugin/fonts`, so `npm run build`
works on servers that cannot reach fonts.bunny.net (common on company networks).

## Updating

After changing the fonts in `vite.config.js` (families, weights or subsets), or upgrading `laravel-vite-plugin`,
refresh the folder on a machine with internet access:

```bash
rm -rf node_modules/.cache/laravel-vite-plugin/fonts
npm run build
rm -rf resources/fonts/vite-cache
cp -r node_modules/.cache/laravel-vite-plugin/fonts resources/fonts/vite-cache
```

If the folder is out of date, the build falls back to downloading the missing files.
