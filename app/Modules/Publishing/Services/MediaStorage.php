<?php

namespace App\Modules\Publishing\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Guarda as mídias numa pasta pública do próprio sistema, porque a Meta baixa
 * as imagens e vídeos por URL no momento da publicação.
 */
class MediaStorage
{
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const VIDEO_MIMES = ['video/mp4', 'video/quicktime'];

    public function __construct(private readonly string $root, private readonly string $baseUrl) {}

    public static function fromConfig(): self
    {
        return new self(
            config('publishing.media_path', public_path('midia')),
            rtrim((string) config('app.url'), '/').'/'.trim(config('publishing.media_url_path', 'midia'), '/'),
        );
    }

    /**
     * Salva o arquivo e devolve [tipo, caminho relativo]. Imagens PNG/WebP viram JPEG,
     * o único formato de imagem aceito pela API do Instagram.
     *
     * @return array{0: 'image'|'video', 1: string}
     */
    public function store(UploadedFile $file): array
    {
        $mime = (string) $file->getMimeType();
        $dir = now()->format('Y/m');
        $this->ensureDir($this->root.'/'.$dir);

        if (in_array($mime, self::VIDEO_MIMES, true)) {
            $name = $dir.'/'.Str::uuid().'.'.($mime === 'video/quicktime' ? 'mov' : 'mp4');
            $file->move($this->root.'/'.$dir, basename($name));

            return ['video', $name];
        }

        if (! in_array($mime, self::IMAGE_MIMES, true)) {
            throw new RuntimeException('Formato não aceito. Use JPG, PNG, WebP, MP4 ou MOV.');
        }

        $name = $dir.'/'.Str::uuid().'.jpg';
        if ($mime === 'image/jpeg') {
            $file->move($this->root.'/'.$dir, basename($name));
        } else {
            $this->convertToJpeg($file->getRealPath(), $mime, $this->root.'/'.$name);
        }

        return ['image', $name];
    }

    public function url(string $path): string
    {
        return $this->baseUrl.'/'.ltrim($path, '/');
    }

    public function absolutePath(string $path): string
    {
        return $this->root.'/'.ltrim($path, '/');
    }

    public function delete(string $path): void
    {
        $full = $this->absolutePath($path);
        if (is_file($full)) {
            @unlink($full);
        }
    }

    private function convertToJpeg(string $source, string $mime, string $target): void
    {
        if (! function_exists('imagecreatefrompng')) {
            throw new RuntimeException('Este servidor não converte PNG/WebP. Envie a imagem em JPG.');
        }

        $image = $mime === 'image/png' ? @imagecreatefrompng($source) : @imagecreatefromwebp($source);
        if (! $image) {
            throw new RuntimeException('Não consegui ler a imagem enviada.');
        }

        // Fundo branco no lugar da transparência.
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imagejpeg($canvas, $target, 92);
        imagedestroy($image);
        imagedestroy($canvas);
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Não consegui criar a pasta {$dir}.");
        }
    }
}
