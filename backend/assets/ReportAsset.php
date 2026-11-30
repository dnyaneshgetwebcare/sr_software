<?php

namespace backend\assets;

use Yii;

/**
 * Helper that exposes the built React report bundle to a Yii2 view.
 *
 * The Vite build emits `report-app/.vite/manifest.json` mapping logical entry
 * names (e.g. `src/main.tsx`) to their hashed output files. We read it here so
 * the view never has to hardcode hashes.
 *
 *   $bundle = ReportAsset::resolve();
 *   echo Html::cssFile($bundle['css'][0]);
 *   echo Html::jsFile($bundle['js'], ['type' => 'module']);
 */
class ReportAsset
{
    const ENTRY = 'src/main.tsx';
    /** Folder name used both inside the app's filesystem root and in URLs. */
    const FOLDER = 'report-app';

    /**
     * Resolves the entry script + css files to load from the build manifest.
     *
     * Disk path lookup: the React bundle is deployed to the application
     * filesystem root next to `index.php` (NOT inside `backend/web/`), because
     * this Yii2 advanced setup boots from the app root. We walk up the
     * @webroot alias until we find the deployed manifest file.
     *
     * URL prefix: derived at runtime from the request's base URL so the page
     * works regardless of where the app is mounted (e.g. `/app_soyara/` in
     * dev, `/` in production).
     *
     * @return array{js: string, css: string[], available: bool, base: string}
     */
    public static function resolve()
    {
        $manifestRel = '/' . self::FOLDER . '/.vite/manifest.json';
        $webroot = Yii::getAlias('@webroot');

        $candidates = [
            $webroot . $manifestRel,
            dirname($webroot) . $manifestRel,
            dirname($webroot, 2) . $manifestRel,
        ];

        $manifestPath = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $manifestPath = $candidate;
                break;
            }
        }

        // URL prefix: combine the app's base URL (e.g. "/app_soyara") with the
        // bundle folder. We deliberately use Request::baseUrl rather than
        // Url::base() so this never returns an absolute URL — relative URLs
        // play nicer with the way the Yii2 view registers the asset.
        $appBase = rtrim(Yii::$app->request->baseUrl, '/');
        $urlBase = $appBase . '/' . self::FOLDER . '/';

        if ($manifestPath === null) {
            return [
                'js' => '',
                'css' => [],
                'available' => false,
                'base' => $urlBase,
            ];
        }

        $json = json_decode(file_get_contents($manifestPath), true);
        if (!is_array($json) || !isset($json[self::ENTRY])) {
            return [
                'js' => '',
                'css' => [],
                'available' => false,
                'base' => $urlBase,
            ];
        }

        $entry = $json[self::ENTRY];

        $jsUrl = isset($entry['file']) ? $urlBase . $entry['file'] : '';

        $cssUrls = [];
        if (!empty($entry['css']) && is_array($entry['css'])) {
            foreach ($entry['css'] as $cssFile) {
                $cssUrls[] = $urlBase . $cssFile;
            }
        }

        return [
            'js' => $jsUrl,
            'css' => $cssUrls,
            'available' => true,
            'base' => $urlBase,
        ];
    }
}
