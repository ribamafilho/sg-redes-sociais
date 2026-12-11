<?php

namespace App\Modules\Publishing\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Recebe arquivos grandes em partes de poucos MB (o servidor web recusa envios grandes de uma vez)
 * e junta tudo numa pasta temporária. O formulário depois manda só o identificador do envio.
 */
class ChunkedUploads
{
    /** Limite da Meta para reels (stories: 100 MB). */
    public const MAX_BYTES = 300 * 1024 * 1024;

    public const STORY_MAX_BYTES = 100 * 1024 * 1024;

    public const MAX_CHUNK_BYTES = 3 * 1024 * 1024;

    public function dir(): string
    {
        return storage_path('app/uploads');
    }

    public function receive(string $id, int $index, int $total, string $name, UploadedFile $chunk): ?string
    {
        if (! Str::isUuid($id) || $total < 1 || $index < 0 || $index >= $total || $total > (int) ceil(self::MAX_BYTES / (2 * 1024 * 1024)) + 1) {
            throw new RuntimeException('Envio inválido.');
        }
        if ($chunk->getSize() > self::MAX_CHUNK_BYTES) {
            throw new RuntimeException('Parte do arquivo maior que o permitido.');
        }
        $parts = $this->dir().'/'.$id;
        if (! is_dir($parts) && ! mkdir($parts, 0750, true) && ! is_dir($parts)) {
            throw new RuntimeException('Não consegui guardar o arquivo no servidor.');
        }
        $chunk->move($parts, (string) $index);
        file_put_contents($parts.'/nome', mb_substr(basename($name), 0, 150));

        $received = count(glob($parts.'/[0-9]*') ?: []);
        if ($received < $total) {
            return null;
        }

        $final = $this->dir().'/'.$id.'.bin';
        $out = fopen($final, 'wb');
        $size = 0;
        for ($i = 0; $i < $total; $i++) {
            $in = fopen($parts.'/'.$i, 'rb');
            $size += stream_copy_to_stream($in, $out);
            fclose($in);
        }
        fclose($out);
        $this->deleteDir($parts.'/');
        file_put_contents($this->dir().'/'.$id.'.nome', mb_substr(basename($name), 0, 150));
        if ($size > self::MAX_BYTES) {
            @unlink($final);
            throw new RuntimeException('O arquivo passa de 300 MB, o limite da Meta para reels.');
        }

        return $id;
    }

    /** Transforma um envio concluído em arquivo para a validação e o armazenamento de sempre. */
    public function file(string $id): UploadedFile
    {
        $path = $this->dir().'/'.$id.'.bin';
        if (! Str::isUuid($id) || ! is_file($path)) {
            throw new RuntimeException('Um dos arquivos enviados não foi encontrado. Envie de novo.');
        }
        $name = @file_get_contents($this->dir().'/'.$id.'.nome') ?: 'arquivo';
        @unlink($this->dir().'/'.$id.'.nome');

        // "test: true" permite mover um arquivo que já está no servidor (não veio direto do formulário).
        return new UploadedFile($path, $name, (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: null, null, true);
    }

    /** Apaga envios abandonados (formulário não salvo). */
    public function cleanup(int $hours = 24): int
    {
        $removed = 0;
        foreach (glob($this->dir().'/*') ?: [] as $entry) {
            if (filemtime($entry) < time() - $hours * 3600) {
                is_dir($entry) ? $this->deleteDir($entry.'/') : @unlink($entry);
                $removed++;
            }
        }

        return $removed;
    }

    private function deleteDir(string $dir): void
    {
        foreach (glob($dir.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
