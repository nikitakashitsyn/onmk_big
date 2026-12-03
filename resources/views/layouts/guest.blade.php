<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700&display=swap">

        <!-- Styles -->
        <link rel="stylesheet" href="{{ asset('css/app.css') }}">

        <!-- Scripts -->
        <script src="{{ asset('js/app.js') }}" defer></script>
        <script>
            (function () {
                try {
                    var root = document.documentElement;
                    var scale = localStorage.getItem('onmk_a11y_font_scale');
                    if (scale !== '100' && scale !== '125' && scale !== '150') {
                        scale = '100';
                    }
                    root.classList.remove('a11y-font-100', 'a11y-font-125', 'a11y-font-150');
                    root.classList.add('a11y-font-' + scale);
                    if (localStorage.getItem('onmk_a11y_high_contrast') === '1') {
                        root.classList.add('a11y-high-contrast');
                    }
                } catch (e) {}
            })();
        </script>
        <link rel="stylesheet" href="{{ asset('css/accessibility.css') }}">
    </head>
    <body>
        <div class="font-sans text-gray-900 antialiased">
            {{ $slot }}
        </div>
        @include('layouts.accessibility')
        <script src="{{ asset('js/accessibility.js') }}" defer></script>
    </body>
</html>
