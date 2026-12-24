<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Web app manifest with the configured app name (APP_NAME, optional APP_SHORT_NAME). Icons, colours, id, start_url
 * and scope come from public/site.webmanifest, which `npm run favicon` keeps up to date; a static file cannot know
 * the name of the installation.
 */
class ManifestController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $manifest = json_decode((string) file_get_contents(public_path('site.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $manifest['name'] = (string) config('app.name');
        $manifest['short_name'] = self::shortName();

        $response = response(
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n",
            200,
            ['Content-Type' => 'application/manifest+json'],
        );

        // Revalidated on every fetch (cheap 304), so a changed name reaches installed apps on their next manifest check.
        $response->setEtag(sha1($response->getContent()));
        $response->headers->set('Cache-Control', 'no-cache, public');
        $response->isNotModified($request);

        return $response;
    }

    /** Home screen label: APP_SHORT_NAME, otherwise APP_NAME (launchers cut off names longer than about 12 characters). */
    public static function shortName(): string
    {
        return (string) (config('app.short_name') ?: config('app.name'));
    }
}
