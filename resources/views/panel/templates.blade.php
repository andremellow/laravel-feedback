<div class="space-y-6">
    @include('feedback::panel.header')

    @foreach ($without as $group)
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('feedback::panel.templates.missing', ['group' => $group->label])">
            <flux:callout.text><flux:callout.link :href="route('feedback.panel.templates.new', ['key' => $group->templateKey])">{{ __('feedback::panel.templates.write', ['key' => $group->templateKey]) }}</flux:callout.link></flux:callout.text>
        </flux:callout>
    @endforeach

    <flux:button :href="route('feedback.panel.templates.new')" icon="plus">{{ __('feedback::panel.templates.new') }}</flux:button>

    <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-white/10 dark:border-white/10">
        @forelse ($templates as $template)
            <li>
                <a href="{{ route('feedback.panel.template', ['template' => $template->id]) }}" class="block space-y-1 p-4 hover:bg-zinc-50 dark:hover:bg-white/5">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="font-medium">{{ $template->key }}</span>
                        <flux:badge size="sm">{{ $template->locale }}</flux:badge>
                        @if ($template->publishedVersion)<flux:badge size="sm" color="green">{{ __('feedback::panel.templates.in_use', ['version' => $template->publishedVersion->version]) }}</flux:badge>@endif
                        @if ($template->draftVersion)<flux:badge size="sm" color="yellow">{{ __('feedback::panel.templates.draft') }}</flux:badge>@endif
                    </span>
                    <span class="block text-sm text-zinc-500 dark:text-zinc-300">{{ ($template->draftVersion ?? $template->publishedVersion)?->subject ?: __('feedback::panel.templates.no_subject') }}</span>
                    @if ($template->purpose)<span class="block text-sm text-zinc-500 dark:text-zinc-300">{{ $template->purpose }}</span>@endif
                </a>
            </li>
        @empty
            <li class="p-4 text-sm">{{ __('feedback::panel.templates.none') }}</li>
        @endforelse
    </ul>

    @if ($templates->hasPages())<flux:pagination :paginator="$templates" />@endif
</div>
