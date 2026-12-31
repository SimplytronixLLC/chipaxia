<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Models\SupportAttachment;
use App\Services\SupportAttachmentService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function download(
        SupportAttachment $attachment
    ): StreamedResponse {
        Gate::authorize('view', $attachment);

        abort_unless(
            $attachment->disk === SupportAttachmentService::DISK,
            404
        );

        $message = $attachment->message;

        abort_unless($message !== null, 404);

        $directory = sprintf(
            'tickets/%d/messages/%d/',
            $message->support_ticket_id,
            $message->id
        );

        abort_unless(
            str_starts_with($attachment->path, $directory),
            404
        );

        $filename = substr(
            $attachment->path,
            strlen($directory)
        );

        abort_unless(
            preg_match(
                '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(png|jpg|jpeg|pdf|txt|log)\z/i',
                $filename
            ) === 1,
            404
        );

        $disk = Storage::disk(
            SupportAttachmentService::DISK
        );

        abort_unless(
            $disk->exists($attachment->path),
            404
        );

        return $disk->download(
            $attachment->path,
            $attachment->original_name,
            [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]
        );
    }
}
