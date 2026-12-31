<?php

namespace App\Services;

use App\Models\SupportAttachment;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SupportAttachmentService
{
    public const DISK = 'support_private';

    public const MAX_FILES = 5;

    public const MAX_SIZE_KB = 10240;

    private const ALLOWED_TYPES = [
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'log' => ['text/plain'],
    ];

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'attachments' => [
                'nullable',
                'array',
                'max:'.self::MAX_FILES,
            ],
            'attachments.*' => [
                'required',
                'file',
                'max:'.self::MAX_SIZE_KB,
                'mimes:png,jpg,jpeg,pdf,txt,log',
                'extensions:png,jpg,jpeg,pdf,txt,log',
            ],
        ];
    }

    /** @param array<mixed> $files */
    public function validateFiles(array $files): void
    {
        Validator::make(
            ['attachments' => $files],
            self::rules()
        )->validate();

        foreach ($files as $index => $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                throw ValidationException::withMessages([
                    "attachments.$index" => 'Invalid uploaded file.',
                ]);
            }

            $extension = strtolower(
                $file->getClientOriginalExtension()
            );

            $mime = $file->getMimeType();

            if (
                ! isset(self::ALLOWED_TYPES[$extension]) ||
                ! in_array(
                    $mime,
                    self::ALLOWED_TYPES[$extension],
                    true
                )
            ) {
                throw ValidationException::withMessages([
                    "attachments.$index" => 'The file content does not match an allowed file type.',
                ]);
            }
        }
    }

    /**
     * @param array<UploadedFile> $files
     * @return list<SupportAttachment>
     */
    public function attach(
        SupportMessage $message,
        User $user,
        array $files
    ): array {
        $ticket = $message->ticket;

        Gate::forUser($user)->authorize('view', $ticket);

        abort_unless(
            (int) $message->user_id === (int) $user->id,
            403
        );

        if ($message->is_internal) {
            Gate::forUser($user)->authorize(
                'internalNote',
                $ticket
            );
        }

        $this->validateFiles($files);

        if ($files === []) {
            return [];
        }

        $disk = Storage::disk(self::DISK);
        $storedPaths = [];

        try {
            return DB::transaction(function () use (
                $message,
                $files,
                $disk,
                &$storedPaths
            ) {
                $lockedMessage = SupportMessage::query()
                    ->lockForUpdate()
                    ->findOrFail($message->id);

                $existingCount = $lockedMessage
                    ->attachments()
                    ->count();

                if (
                    $existingCount + count($files)
                    > self::MAX_FILES
                ) {
                    throw ValidationException::withMessages([
                        'attachments' => 'A maximum of five attachments is allowed per message.',
                    ]);
                }

                $attachments = [];

                foreach ($files as $file) {
                    $extension = strtolower(
                        $file->getClientOriginalExtension()
                    );

                    $directory = sprintf(
                        'tickets/%d/messages/%d',
                        $lockedMessage->support_ticket_id,
                        $lockedMessage->id
                    );

                    $filename = Str::uuid().'.'.$extension;

                    $expectedPath = $directory.'/'.$filename;

                    $storedPaths[] = $expectedPath;

                    $path = $disk->putFileAs(
                        $directory,
                        $file,
                        $filename
                    );

                    if ($path === false) {
                        throw new RuntimeException(
                            'Unable to store support attachment.'
                        );
                    }

                    $attachment = new SupportAttachment([
                        'original_name' => $this->safeOriginalName(
                            $file->getClientOriginalName()
                        ),
                        'disk' => self::DISK,
                        'path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'size_bytes' => $file->getSize(),
                    ]);

                    $lockedMessage->attachments()->save(
                        $attachment
                    );

                    $attachments[] = $attachment;
                }

                return $attachments;
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                try {
                    $disk->delete($path);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(
            str_replace('\\', '/', $name)
        );

        $name = preg_replace(
            '/[\x00-\x1F\x7F]/u',
            '',
            $name
        ) ?? '';

        $name = trim($name);

        return $name === ''
            ? 'attachment'
            : Str::limit($name, 200, '');
    }
}
