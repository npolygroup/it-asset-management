<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Services\Support\AttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves private files. Access follows the owning record: loading the owner
 * goes through its global scope, so a file of another unit resolves to 404.
 */
class AttachmentController extends Controller
{
    public function show(Request $request, Attachment $attachment): StreamedResponse
    {
        $owner = $attachment->attachable;
        abort_if($owner === null, 404);
        Gate::authorize('view', $owner);

        $inline = str_starts_with($attachment->mime_type, 'image/') || $attachment->mime_type === 'application/pdf';

        return Storage::disk($attachment->disk)->response(
            $attachment->path,
            $attachment->original_name,
            [
                'Content-Type' => $attachment->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
                'Cache-Control' => 'private, max-age=600',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }

    public function destroy(Request $request, Attachment $attachment, AttachmentService $attachments): RedirectResponse
    {
        $owner = $attachment->attachable;
        abort_if($owner === null, 404);
        Gate::authorize('update', $owner);

        $attachments->delete($attachment);

        activity('asset')->causedBy($request->user())->performedOn($owner)->event('attachment_deleted')
            ->log("Removed file {$attachment->original_name}");

        return back()->with('success', 'File removed.');
    }
}
