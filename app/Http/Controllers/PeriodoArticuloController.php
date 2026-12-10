<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PeriodoArticulo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PeriodoArticuloController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $periodos = PeriodoArticulo::latest('fecha_inicio')->get();
        return view('periodos.create', compact('periodos'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->guardarPeriodo($request);

        return redirect()->route('periodos.create')
            ->with('success', 'Periodo de artículo creado exitosamente.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $periodo = PeriodoArticulo::findOrFail($id);
        return view('periodos.edit', compact('periodo'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $this->guardarPeriodo($request, (int) $id);

        return redirect()->route('periodos.create')
            ->with('success', 'Periodo de artículo actualizado exitosamente.');
    }

    private function guardarPeriodo(Request $request, ?int $id = null): void
    {
        $dates = $request->validate([
            'fecha_inicio' => 'required|date_format:Y-m-d',
            'fecha_fin' => 'required|date_format:Y-m-d|after_or_equal:fecha_inicio',
        ]);

        DB::transaction(function () use ($id, $dates) {
            $overlap = PeriodoArticulo::where('fecha_inicio', '<=', $dates['fecha_fin'])
                ->where('fecha_fin', '>=', $dates['fecha_inicio'])
                ->when($id !== null, fn ($query) => $query->where('id_periodo', '!=', $id))
                ->lockForUpdate()->first();
            if ($overlap) {
                throw ValidationException::withMessages(['fecha_inicio' => 'Las fechas se solapan con un periodo existente.']);
            }

            $period = $id === null ? new PeriodoArticulo() : PeriodoArticulo::lockForUpdate()->findOrFail($id);
            $period->fill($dates)->save();
        }, 3);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $periodo = PeriodoArticulo::findOrFail($id);
        $periodo->delete();

        return redirect()->route('periodos.create')
            ->with('success', 'Periodo de artículo eliminado exitosamente.');
    }
}