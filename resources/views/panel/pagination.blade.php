@if ($paginator->hasPages())
    <nav class="feedback-pagination" aria-label="{{ __('feedback::panel.pagination.label') }}">
        @if ($paginator->onFirstPage())
            <span class="feedback-muted">{{ __('feedback::panel.pagination.previous') }}</span>
        @else
            <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled">{{ __('feedback::panel.pagination.previous') }}</button>
        @endif
        <span>{{ method_exists($paginator, 'lastPage') ? $paginator->currentPage().' / '.$paginator->lastPage() : $paginator->currentPage() }}</span>
        @if ($paginator->hasMorePages())
            <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled">{{ __('feedback::panel.pagination.next') }}</button>
        @else
            <span class="feedback-muted">{{ __('feedback::panel.pagination.next') }}</span>
        @endif
    </nav>
@endif
