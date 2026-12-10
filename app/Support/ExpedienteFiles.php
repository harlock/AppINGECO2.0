<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ExpedienteFiles
{
    private array $created = [];

    public static function transaction(Closure $operation): mixed
    {
        $files = new self();

        try {
            return DB::transaction(fn () => $operation($files));
        } catch (Throwable $error) {
            foreach ($files->created as $path) {
                try {
                    Storage::disk('local')->delete($path);
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            throw $error;
        }
    }

    public function store(UploadedFile $file, string $folder): string
    {
        $path = $file->store('expedientes/' . $folder, 'local');
        if (!$path) {
            throw new RuntimeException('No se pudo guardar el archivo del expediente.');
        }

        $this->created[] = $path;

        return $path;
    }

    public static function path(?string $path): ?string
    {
        if (!$path || str_contains($path, "\\") || str_starts_with($path, '/')
            || in_array('..', explode('/', $path), true) || preg_match('/[[:cntrl:]]/', $path)) {
            return null;
        }

        $disk = str_starts_with($path, 'expedientes/') ? 'local' : 'public';
        $file = Storage::disk($disk)->path($path);

        return is_file($file) ? $file : null;
    }

    public static function download(?string $path, ?string $name = null)
    {
        $file = self::path($path);
        abort_if($file === null, 404, 'El archivo del expediente no está disponible.');

        return response()->download($file, $name);
    }
}
