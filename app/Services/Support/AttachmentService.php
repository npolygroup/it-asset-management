<?php

namespace App\Services\Support;

use App\Enums\AttachmentCategory;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores uploads on the PRIVATE disk (storage/app/private, never web-accessible).
 * Files are served only by AttachmentController after an authorization check.
 * File type/size validation happens in the FormRequest before this is called.
 */
class AttachmentService
{
    public const DISK = 'local';

    public function store(Model $owner, UploadedFile $file, AttachmentCategory $category, ?User $actor): Attachment
    {
        // Extension comes from the detected content type, never from the client file name.
        $extension = $file->guessExtension() ?: 'bin';
        $directory = 'attachments/'.Str::kebab(class_basename($owner)).'/'.now()->format('Y/m');
        $path = $file->storeAs($directory, Str::random(40).'.'.$extension, self::DISK);

        $attachment = (new Attachment)->forceFill([
            'attachable_type' => $owner->getMorphClass(),
            'attachable_id' => $owner->getKey(),
            'category' => $category,
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'uploaded_by' => $actor?->id,
            'created_at' => now(),
        ]);
        $attachment->save();

        return $attachment;
    }

    public function delete(Attachment $attachment): void
    {
        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->delete();
    }
}
