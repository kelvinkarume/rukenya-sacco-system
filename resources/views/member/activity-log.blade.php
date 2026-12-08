<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Activity log') }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                @forelse ($activityLogs as $activityLog)
                    <article class="border-b border-gray-200 py-4 last:border-0">
                        <p class="font-medium text-gray-900">{{ $activityLog->action }}</p>
                        @if ($activityLog->description)
                            <p class="mt-1 text-sm text-gray-600">{{ $activityLog->description }}</p>
                        @endif
                        <time class="mt-1 block text-xs text-gray-500" datetime="{{ $activityLog->created_at->toIso8601String() }}">
                            {{ $activityLog->created_at->format('d M Y, H:i') }}
                        </time>
                    </article>
                @empty
                    <p class="text-gray-600">No account activity has been recorded yet.</p>
                @endforelse

                <div class="mt-4">{{ $activityLogs->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
