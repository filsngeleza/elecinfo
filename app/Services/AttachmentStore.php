<?php

namespace App\Services;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stockage des fichiers clients (ENF-SEC-11) : type réel vérifié par son contenu, taille limitée,
 * nom aléatoire, disque privé hors racine web. L'analyse antivirus (ClamAV) n'est pas disponible
 * sur l'hébergement mutualisé OVH : elle est prévue par un service externe à valider (voir docs/securite.md).
 */
class AttachmentStore
{
    public const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function store(UploadedFile $file, Model $owner, ?int $userId = null): Attachment
    {
        [$mime, $ext] = $this->inspect($file, self::ALLOWED);

        $dir = 'private/attachments/'.now()->format('Y/m');
        $name = Str::uuid()->toString().'.'.$ext;
        $path = $file->storeAs($dir, $name, ['disk' => 'local']);

        $original = self::safeName($file->getClientOriginalName(), $name);

        return $owner->morphMany(Attachment::class, 'attachable')->create([
            'disk' => 'local',
            'path' => $path,
            'original_name' => $original,
            'mime' => $mime,
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'uploaded_by' => $userId,
        ]);
    }

    /**
     * Vérifie le type réel (par le contenu), la taille et l'absence de contenu actif dans les PDF.
     *
     * @param  array<string, string>  $allowed  type MIME => extension
     * @return array{0: string, 1: string} [type MIME, extension]
     */
    public function inspect(UploadedFile $file, array $allowed, ?int $maxKb = null): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        if (! isset($allowed[$mime])) {
            throw ValidationException::withMessages(['files' => __('Type de fichier non autorisé : :name', ['name' => $file->getClientOriginalName()])]);
        }
        if ($file->getSize() > ($maxKb ?? config('elecinfo.uploads.max_kb')) * 1024) {
            throw ValidationException::withMessages(['files' => __('Fichier trop lourd : :name', ['name' => $file->getClientOriginalName()])]);
        }
        if ($mime === 'application/pdf' && $this->pdfLooksActive($file->getRealPath())) {
            throw ValidationException::withMessages(['files' => __('Ce PDF contient du contenu actif et a été refusé : :name', ['name' => $file->getClientOriginalName()])]);
        }

        return [$mime, $allowed[$mime]];
    }

    public static function safeName(string $original, string $fallback): string
    {
        return Str::limit(preg_replace('/[^\pL\pN\s._-]+/u', '_', $original), 180, '') ?: $fallback;
    }

    /** Refuse les PDF contenant du JavaScript ou des actions automatiques. */
    private function pdfLooksActive(string $path): bool
    {
        $head = (string) file_get_contents($path, false, null, 0, 5 * 1024 * 1024);

        return (bool) preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|OpenAction\s*<<[^>]*/JS)\b#', $head);
    }
}
