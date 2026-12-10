<div class="row g-3">
    <label class="col-sm-6" for="fecha_inicio">Fecha de inicio
        <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio"
            value="{{ old('fecha_inicio', $periodo->fecha_inicio ?? '') }}" required>
    </label>
    <label class="col-sm-6" for="fecha_fin">Fecha de cierre
        <input type="date" class="form-control" id="fecha_fin" name="fecha_fin"
            value="{{ old('fecha_fin', $periodo->fecha_fin ?? '') }}" required>
    </label>
</div>
