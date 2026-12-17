<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Gestion documentaire (M16) : création, versions immuables, verrouillage, journal des actions. */
class DocumentService
{
    /** Types acceptés : PDF, images, Word et Excel (type vérifié sur le contenu du fichier). */
    public const ALLOWED = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    public const MAX_KB = 20480;

    public function __construct(private AttachmentStore $files) {}

    public function create(array $data, UploadedFile $file, ?User $by = null): Document
    {
        return DB::transaction(function () use ($data, $file, $by) {
            $doc = Document::query()->create([...$data, 'created_by' => $by?->id, 'current_version' => 0]);
            $this->addVersion($doc, $file, $by, 'Version initiale');
            Audit::log('document.created', $doc, ['title' => $doc->title, 'category' => $doc->category], $by?->id);

            return $doc->refresh();
        });
    }

    public function addVersion(Document $doc, UploadedFile $file, ?User $by = null, ?string $note = null): DocumentVersion
    {
        if ($doc->isLocked()) {
            throw ValidationException::withMessages(['file' => 'Ce document est verrouillé (document signé ou figé) : aucune nouvelle version n\'est possible.']);
        }
        [$mime, $ext] = $this->files->inspect($file, self::ALLOWED, self::MAX_KB);

        return DB::transaction(function () use ($doc, $file, $by, $note, $mime, $ext) {
            $doc = Document::query()->lockForUpdate()->findOrFail($doc->id);
            $next = $doc->current_version + 1;
            $name = Str::uuid()->toString().'.'.$ext;
            $path = $file->storeAs('private/documents/'.now()->format('Y/m'), $name, ['disk' => 'local']);

            $version = $doc->versions()->create([
                'version' => $next,
                'disk' => 'local',
                'path' => $path,
                'original_name' => AttachmentStore::safeName($file->getClientOriginalName(), $name),
                'mime' => $mime,
                'size' => $file->getSize(),
                'sha256' => hash_file('sha256', $file->getRealPath()),
                'note' => $note ? Str::limit($note, 250, '') : null,
                'uploaded_by' => $by?->id,
            ]);
            $doc->forceFill(['current_version' => $next])->save();
            if ($next > 1) {
                Audit::log('document.version', $doc, ['version' => $next], $by?->id);
            }

            return $version;
        });
    }

    public function lock(Document $doc, User $by): Document
    {
        if (! $doc->isLocked()) {
            $doc->forceFill(['locked_at' => now(), 'locked_by' => $by->id])->save();
            Audit::log('document.locked', $doc, ['version' => $doc->current_version], $by->id);
        }

        return $doc;
    }

    /** Suppression : un document verrouillé (PV signé) est conservé. Les fichiers sont retirés du disque. */
    public function delete(Document $doc, User $by): void
    {
        if ($doc->isLocked()) {
            throw ValidationException::withMessages(['document' => 'Un document verrouillé ne peut pas être supprimé.']);
        }
        DB::transaction(function () use ($doc, $by) {
            $paths = $doc->versions()->get(['disk', 'path']);
            Audit::log('document.deleted', $doc, ['title' => $doc->title], $by->id);
            $doc->delete();
            DB::afterCommit(fn () => $paths->each(fn ($v) => Storage::disk($v->disk)->delete($v->path)));
        });
    }
}
