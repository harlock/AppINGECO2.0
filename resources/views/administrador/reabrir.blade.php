@extends('layouts.app')

@section('content')
<div class="container py-4">
    <h1 class="h3">Reabrir expediente</h1>
    <p>{{ $article->titulo }} · {{ \App\Models\Articulo::STATUSES[$article->estado] ?? 'Sin clasificar' }}</p>
    @include('components.operation-feedback')
    <form method="POST" action="{{ route('article.reopen.update', $article) }}" class="bg-white border rounded p-3 mb-4">
        @csrf
        @method('PUT')
        <label class="form-label w-100">Qué debe corregirse
            <select class="form-select" name="action" required>
                <option value="">Selecciona una acción</option>
                @foreach ($actions as $value => $label)
                    <option value="{{ $value }}" @selected(old('action') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <p class="text-muted">Después de que el autor guarde la corrección, el expediente volverá a la bandeja de asignación.</p>
        <label class="form-label w-100">Motivo de la reapertura
            <textarea class="form-control" name="reason" maxlength="255" required>{{ old('reason') }}</textarea>
        </label>
        <button class="btn btn-primary">Reabrir expediente</button>
    </form>
    <h2 class="h5">Historial de reaperturas</h2>
    @forelse ($history as $entry)
        <p class="border-bottom pb-2">{{ $actions[$entry->action] ?? $entry->action }} · {{ $entry->created_at }} · Cuenta {{ $entry->admin_id }}<br>{{ $entry->reason }}</p>
    @empty
        <p>No hay reaperturas registradas.</p>
    @endforelse
    {{ $history->links() }}
</div>
@endsection
