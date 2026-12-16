<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Médiathèque (ENF-PERF) : chaque image téléversée est réorientée, débarrassée de ses métadonnées
 * (EXIF, coordonnées GPS) et convertie en WebP dans plusieurs largeurs pour srcset.
 */
class MediaProcessor
{
    public const WIDTHS = [480, 960, 1600];

    public const MAX_WIDTH = 2400;

    /** Traite le fichier déjà stocké sur le disque public et renvoie les attributs à enregistrer. */
    public function process(string $storedPath): array
    {
        $disk = Storage::disk('public');
        $absolute = $disk->path($storedPath);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($absolute) ?: 'application/octet-stream';
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $disk->delete($storedPath);
            throw ValidationException::withMessages(['data.path' => 'Format non accepté : JPEG, PNG ou WebP uniquement.']);
        }

        try {
            $manager = new ImageManager(Driver::class, autoOrientation: true, strip: true);
            $image = $manager->decodePath($absolute)->orient();
            $image->scaleDown(width: self::MAX_WIDTH);
            $width = $image->width();
            $height = $image->height();

            $base = preg_replace('/\.[a-z0-9]+$/i', '', $storedPath);
            $mainPath = $base.'.webp';
            $disk->put($mainPath, (string) $image->encode(new WebpEncoder(quality: 82, strip: true)));

            $variants = [];
            foreach (self::WIDTHS as $w) {
                if ($w >= $width) {
                    continue;
                }
                $variant = (clone $image)->scaleDown(width: $w);
                $p = $base.'-'.$w.'.webp';
                $disk->put($p, (string) $variant->encode(new WebpEncoder(quality: 80, strip: true)));
                $variants[$w] = $p;
            }
            $variants[$width] = $mainPath;
            ksort($variants);
        } catch (Throwable $e) {
            $disk->delete($storedPath);
            throw ValidationException::withMessages(['data.path' => 'Image illisible ou corrompue.']);
        }

        if ($mainPath !== $storedPath) {
            $disk->delete($storedPath); // l'original (avec métadonnées) n'est pas conservé
        }

        return [
            'path' => $mainPath,
            'variants' => $variants,
            'mime' => 'image/webp',
            'size' => $disk->size($mainPath),
            'width' => $width,
            'height' => $height,
        ];
    }

    public function delete(Media $media): void
    {
        $disk = Storage::disk('public');
        $disk->delete(array_unique(array_filter([$media->path, ...array_values($media->variants ?? [])])));
    }
}
