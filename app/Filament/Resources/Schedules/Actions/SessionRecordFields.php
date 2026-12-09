<?php

declare(strict_types=1);

namespace App\Filament\Resources\Schedules\Actions;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;

/**
 * The session record fields shared by completing an appointment and editing its record afterwards.
 */
final class SessionRecordFields
{
    /** Where uploads wait on the private disk until they are moved into the appointment's attachments. */
    public const string UPLOAD_DIRECTORY = 'session-uploads';

    public static function sessionNote(): RichEditor
    {
        return RichEditor::make('session_note')
            ->label('Session note')
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'highlight'],
                ['h2', 'h3', 'bulletList', 'orderedList', 'blockquote'],
                ['link', 'horizontalRule'],
                ['undo', 'redo'],
            ])
            ->extraInputAttributes(['style' => 'min-height: 14rem;'])
            ->maxLength(65000)
            ->helperText('Only you, managers and admins can read this note.');
    }

    public static function nextStep(): Textarea
    {
        return Textarea::make('next_step')
            ->label('Next step')
            ->rows(2)
            ->placeholder('e.g. Book a follow-up in two weeks');
    }

    public static function attachments(): FileUpload
    {
        return FileUpload::make('attachments')
            ->label('Attach files')
            ->helperText('Worksheets, letters or forms from the session. Stored privately: only you, managers and admins can download them.')
            ->disk('local')
            ->directory(self::UPLOAD_DIRECTORY)
            ->visibility('private')
            ->multiple()
            ->maxFiles(10)
            ->maxSize(20 * 1024)
            ->acceptedFileTypes([
                'application/pdf',
                'image/jpeg',
                'image/png',
                'image/heic',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain',
            ])
            ->storeFileNamesIn('attachment_names');
    }

    /**
     * Pair each uploaded path with the name the counsellor's file had.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function uploadedFiles(array $data): array
    {
        $paths = array_values(array_filter((array) ($data['attachments'] ?? []), is_string(...)));
        $names = (array) ($data['attachment_names'] ?? []);

        $files = [];

        foreach ($paths as $path) {
            $files[$path] = (string) ($names[$path] ?? basename($path));
        }

        return $files;
    }
}
