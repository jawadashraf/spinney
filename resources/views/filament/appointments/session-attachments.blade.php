@php
    /** @var \Illuminate\Support\Collection<int, \Spatie\MediaLibrary\MediaCollections\Models\Media> $files */
    $files = $getState() ?? collect();
@endphp

@if ($files->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">No files attached.</p>
@else
    <ul class="space-y-1 text-sm">
        @foreach ($files as $file)
            <li class="flex items-center gap-2">
                <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4 text-gray-400" />
                <a href="{{ route('session-attachments.download', $file) }}" class="text-primary-600 hover:underline dark:text-primary-400">
                    {{ $file->file_name }}
                </a>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $file->human_readable_size }} &middot; {{ $file->created_at?->format('d M Y') }}</span>
            </li>
        @endforeach
    </ul>
@endif
