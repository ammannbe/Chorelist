{{-- https://realfavicongenerator.net
     The manifest and the home screen title carry APP_NAME (ManifestController): after `npm run favicon` put these two
     lines back (ManifestTest). --}}
<link rel="icon" type="image/png" href="/favicon-96x96.png?v=e53210f5" sizes="96x96" />
<link rel="icon" type="image/svg+xml" href="/favicon.svg?v=e53210f5" />
<link rel="shortcut icon" href="/favicon.ico?v=e53210f5" />
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=e53210f5" />
<meta name="apple-mobile-web-app-title" content="{{ \App\Http\Controllers\ManifestController::shortName() }}" />
<link rel="manifest" href="/manifest.webmanifest" />
