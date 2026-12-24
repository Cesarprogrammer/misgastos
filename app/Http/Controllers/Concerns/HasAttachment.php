<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Un archivo (PDF o foto) por registro, guardado en el disco privado: solo se descarga con sesión. */
trait HasAttachment
{
    public const ATTACHMENT_MAX_KB = 10240;

    protected function attachFile(Request $request, Model $record, string $folder): void
    {
        $request->validate(
            ['file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:'.self::ATTACHMENT_MAX_KB],
            ['file.mimes' => 'Solo se aceptan PDF o fotos (JPG, PNG, WEBP).', 'file.max' => 'El archivo no puede pesar más de 10 MB.', 'file.uploaded' => 'No se pudo subir el archivo.'],
        );
        $file = $request->file('file');
        $old = $record->file_path;
        $path = $file->store("{$folder}/{$record->user_id}", 'local');

        $record->forceFill([
            'file_path' => $path,
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 150),
            'file_mime' => $file->getMimeType(),
            'file_size' => $file->getSize(),
        ])->save();

        if ($old && $old !== $path) Storage::disk('local')->delete($old);
    }

    protected function attachmentResponse(Model $record)
    {
        abort_unless($record->file_path && Storage::disk('local')->exists($record->file_path), 404, 'Este documento no tiene archivo.');
        return Storage::disk('local')->response($record->file_path, $record->file_name, ['Content-Type' => $record->file_mime ?: 'application/octet-stream']);
    }

    protected function detachFile(Model $record): void
    {
        if ($record->file_path) Storage::disk('local')->delete($record->file_path);
        $record->forceFill(['file_path' => null, 'file_name' => null, 'file_mime' => null, 'file_size' => null])->save();
    }
}
