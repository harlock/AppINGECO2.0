@extends('layouts.app')

@section('content')
<div class="container py-4">
    <h1 class="h3">Solicitudes de retiro</h1>
    @include('components.operation-feedback')
    @forelse ($requests as $item)
        <article class="card mb-3">
            <div class="card-body">
                <h2 class="h5">{{ $item->titulo }}</h2>
                <p class="text-muted">Expediente {{ $item->article_id }} · Cuenta solicitante {{ $item->author_id }}</p>
                <p>{{ $item->reason }}</p>
                @if ($item->decision)
                    <p>{{ $item->decision === 'authorized' ? 'Autorizado' : 'Rechazado' }} · {{ $item->decision_reason }}</p>
                @else
                    <form method="POST" action="{{ route('withdrawals.update', $item->id) }}">
                        @csrf
                        @method('PUT')
                        <label class="form-label w-100">Motivo de la decisión
                            <textarea class="form-control" name="decision_reason" required maxlength="500"></textarea>
                        </label>
                        <button class="btn btn-danger" name="decision" value="authorized">Autorizar retiro</button>
                        <button class="btn btn-outline-secondary" name="decision" value="rejected">Rechazar solicitud</button>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <p>No hay solicitudes de retiro.</p>
    @endforelse
    {{ $requests->links() }}
</div>
@endsection
