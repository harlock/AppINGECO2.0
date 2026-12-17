<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'CFP INGECO') }}</title>

    <!-- Scripts -->
    <script src="{{ asset('js/app.js') }}" defer></script>
    <script type="text/javascript" src="{{asset("js/app.js")}}"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-MrcW6ZMFYlzcLA8Nl+NtUVF0sA7MsXsP1UyJoMp4YLEuNSfAP+JcXn/tWtIaxVXM" crossorigin="anonymous"></script>

    <!-- Fonts -->
    <link rel="dns-prefetch" href="//fonts.gstatic.com">
    <link href="https://fonts.googleapis.com/css?family=Inter" rel="stylesheet">

    <script defer src="https://use.fontawesome.com/releases/v5.0.13/js/solid.js" integrity="sha384-tzzSw1/Vo+0N5UhStP3bvwWPq+uvzCMfrN1fEFe+xBmv1C/AtVX5K0uZtmcHitFZ" crossorigin="anonymous">
    </script>
    <script defer src="https://use.fontawesome.com/releases/v5.0.13/js/fontawesome.js" integrity="sha384-6OIrr52G08NpOFSZdxxz1xdNSndlD4vdcf/q2myIUVO0VsqaGHJsB0RaBE01VTOY" crossorigin="anonymous">
    </script>
    <!-- Styles -->
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/forms.css') }}">
    <link rel="stylesheet" href="{{ asset('css/article-status.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin-sidebar.css') }}">
    <script>
        function obtAnioActual() {
            var fecha = new Date();
            var anio = fecha.getFullYear();
            const year = document.getElementById("anio_actual");
            if (year) year.textContent = anio;
        }
    </script>
</head>

<body class="ingeco-ui">
    @php
        $sidebarLayout = in_array(auth()->user()?->activeRole(), [
            \App\Models\UserRole::ADMIN, \App\Models\UserRole::REVIEWER, \App\Models\UserRole::AUTHOR, \App\Models\UserRole::LEADER,
        ], true);
    @endphp
    @unless ($sidebarLayout)
        <x-menu />
    @endunless
    <div id="app" @class(['admin-layout' => $sidebarLayout])>
        @if ($sidebarLayout)
            <x-role-sidebar />
        @endif
        <main @class(['py-4 justify-content-center bg-gray-100', 'admin-main' => $sidebarLayout])>
            @yield('content')
        </main>
    </div>

    <script type="text/javascript">
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function(tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        })
        var modalTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="modal"]'))
        var modalList = modalTriggerList.map(function(modalTriggerEl) {
            return new bootstrap.Modal(modalTriggerEl)
        })
    </script>
    @auth
        <dialog id="document-preview" aria-labelledby="preview-title" class="border rounded p-4 shadow"
            style="box-sizing: border-box; width: min(52rem, calc(100vw - 2rem)); max-height: 88vh; overflow: auto; overflow-wrap: anywhere;">
            <h2 id="preview-title" class="h4">Revisa los archivos antes de enviar</h2>
            <p>Comprueba el contenido y el nombre de cada archivo. Puedes volver y reemplazar cualquiera.</p>
            <p class="small text-muted">La vista previa de DOCX muestra el texto. Usa «Ver archivo» para consultar el original.</p>
            <div data-evaluation-summary hidden></div>
            <div data-documents></div>
            <div class="d-flex flex-wrap gap-2 justify-content-end">
                <button type="button" class="btn btn-outline-secondary" data-cancel>Volver y corregir</button>
                <button type="button" class="btn btn-primary" data-confirm>Confirmar envío</button>
            </div>
        </dialog>
        <script defer src="{{ asset('js/vendor/mammoth.browser.min.js') }}"></script>
        <script defer src="{{ asset('js/document-preview.js') }}"></script>
    @endauth
    @stack("scripts")
</body>

</html>
