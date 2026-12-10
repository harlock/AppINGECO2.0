@if (session('success'))
    <div class="alert alert-success" role="status">{{ session('success') }}</div>
@endif
@if (session('error') || $errors->any())
    <div class="alert alert-danger" role="alert">
        @if (session('error'))
            <p class="mb-0">{{ session('error') }}</p>
        @endif
        @if ($errors->any())
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
