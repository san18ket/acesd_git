<?php
declare(strict_types=1);

/**
 * Vite Production & Development Asset Loader
 * Integrates strictly with centralized appUrl() so subdirectory, renamed,
 * and space-containing paths work without a running Node.js server.
 */

function getViteManifest(): array
{
    static $manifest = null;
    if ($manifest !== null) {
        return $manifest;
    }

    $candidates = [
        ASSETS_PATH . DIRECTORY_SEPARATOR . 'dist' . DIRECTORY_SEPARATOR . '.vite' . DIRECTORY_SEPARATOR . 'manifest.json',
        ASSETS_PATH . DIRECTORY_SEPARATOR . 'dist' . DIRECTORY_SEPARATOR . 'manifest.json',
    ];

    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            $raw = @file_get_contents($path);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $manifest = $decoded;
                return $manifest;
            }
        }
    }

    if (function_exists('logAppError')) {
        logAppError('Vite production manifest missing or unreadable in assets/dist/. Run npm run build.', 'error');
    }

    $manifest = [];
    return $manifest;
}

/**
 * Detect active local Vite dev server ONLY when APP_ENV !== 'production'
 * and an explicit storage/.vite-hot marker exists.
 */
function getViteDevServerOrigin(): string
{
    if (defined('APP_ENV') && APP_ENV === 'production') {
        return '';
    }
    $hotFile = STORAGE_PATH . DIRECTORY_SEPARATOR . '.vite-hot';
    if (!is_file($hotFile) || !is_readable($hotFile)) {
        return '';
    }
    $url = trim((string)@file_get_contents($hotFile));
    if ($url === '' || !preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $url)) {
        return '';
    }
    return rtrim($url, '/');
}

/**
 * Render compiled Vite stylesheet and module script tags for the given entry keys.
 *
 * @param array<int, string> $entries e.g. ['assets/src/css/frontend.css', 'assets/src/js/frontend.js']
 */
function renderViteAssets(array $entries): string
{
    $devOrigin = getViteDevServerOrigin();
    if ($devOrigin !== '') {
        $html = '<script type="module" src="' . e($devOrigin . '/@vite/client') . '"></script>' . "\n";
        foreach ($entries as $entry) {
            $entryClean = ltrim($entry, '/');
            if (str_ends_with($entryClean, '.css')) {
                $html .= '<link rel="stylesheet" href="' . e($devOrigin . '/' . $entryClean) . '" />' . "\n";
            } else {
                $html .= '<script type="module" src="' . e($devOrigin . '/' . $entryClean) . '"></script>' . "\n";
            }
        }
        return $html;
    }

    $manifest = getViteManifest();
    if (empty($manifest)) {
        return "<!-- Missing compiled Vite production assets (run npm run build) -->\n";
    }

    $emittedCss = [];
    $emittedJs  = [];
    $html       = '';

    $emitCss = static function (string $relFile) use (&$emittedCss, &$html): void {
        if ($relFile === '' || isset($emittedCss[$relFile])) {
            return;
        }
        $emittedCss[$relFile] = true;
        $html .= '<link rel="stylesheet" href="' . e(appUrl('assets/dist/' . ltrim($relFile, '/'))) . '" />' . "\n";
    };

    $emitJs = static function (string $relFile) use (&$emittedJs, &$html): void {
        if ($relFile === '' || isset($emittedJs[$relFile])) {
            return;
        }
        $emittedJs[$relFile] = true;
        $html .= '<script type="module" src="' . e(appUrl('assets/dist/' . ltrim($relFile, '/'))) . '"></script>' . "\n";
    };

    foreach ($entries as $entry) {
        $key = ltrim($entry, '/');
        if (!isset($manifest[$key]) || !is_array($manifest[$key])) {
            if (function_exists('logAppError')) {
                logAppError('Vite manifest entry missing: ' . $key, 'warning');
            }
            continue;
        }
        $item = $manifest[$key];

        if (!empty($item['css']) && is_array($item['css'])) {
            foreach ($item['css'] as $cssFile) {
                $emitCss((string)$cssFile);
            }
        }

        if (!empty($item['imports']) && is_array($item['imports'])) {
            foreach ($item['imports'] as $importKey) {
                if (isset($manifest[$importKey]['css']) && is_array($manifest[$importKey]['css'])) {
                    foreach ($manifest[$importKey]['css'] as $impCss) {
                        $emitCss((string)$impCss);
                    }
                }
            }
        }

        $file = (string)($item['file'] ?? '');
        if ($file !== '') {
            if (str_ends_with($file, '.css')) {
                $emitCss($file);
            } elseif (str_ends_with($file, '.js')) {
                $emitJs($file);
            }
        }
    }

    return $html;
}
