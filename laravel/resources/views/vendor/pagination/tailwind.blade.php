@if ($paginator->hasPages())
    @php
        $renderElements = $elements;
        if (method_exists($paginator, 'onEachSide') && method_exists($paginator, 'lastPage')) {
            $paginator->onEachSide(1);
            $window = \Illuminate\Pagination\UrlWindow::make($paginator);
            $renderElements = array_filter([
                $window['first'],
                is_array($window['slider']) ? '...' : null,
                $window['slider'],
                is_array($window['last']) ? '...' : null,
                $window['last'],
            ]);
        }
    @endphp

    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="w-full">
        {{-- Mobile Compact View --}}
        <div class="flex items-center justify-between gap-2 sm:hidden">
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 text-xs font-bold text-slate-400 bg-white border border-slate-200 rounded-xl cursor-not-allowed">
                    {!! __('pagination.previous') !!}
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 hover:text-[#063f5c] transition-colors">
                    {!! __('pagination.previous') !!}
                </a>
            @endif

            @if (method_exists($paginator, 'currentPage') && method_exists($paginator, 'lastPage'))
                <span class="text-xs font-semibold text-slate-600 tabular-nums whitespace-nowrap">
                    Hal. {{ number_format($paginator->currentPage()) }} / {{ number_format($paginator->lastPage()) }}
                </span>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 hover:text-[#063f5c] transition-colors">
                    {!! __('pagination.next') !!}
                </a>
            @else
                <span aria-disabled="true" class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 text-xs font-bold text-slate-400 bg-white border border-slate-200 rounded-xl cursor-not-allowed">
                    {!! __('pagination.next') !!}
                </span>
            @endif
        </div>

        {{-- Desktop & Tablet Responsive View --}}
        <div class="hidden sm:flex sm:flex-wrap sm:items-center sm:justify-between gap-3 w-full min-w-0">
            <div class="shrink-0">
                <p class="text-xs font-medium text-slate-600 leading-5 whitespace-nowrap tabular-nums">
                    {!! __('Showing') !!}
                    @if ($paginator->firstItem())
                        <span class="font-bold text-slate-800">{{ number_format($paginator->firstItem()) }}</span>
                        {!! __('to') !!}
                        <span class="font-bold text-slate-800">{{ number_format($paginator->lastItem()) }}</span>
                    @else
                        <span class="font-bold text-slate-800">{{ number_format($paginator->count()) }}</span>
                    @endif
                    @if (method_exists($paginator, 'total'))
                        {!! __('of') !!}
                        <span class="font-bold text-slate-800">{{ number_format($paginator->total()) }}</span>
                    @endif
                    {!! __('results') !!}
                </p>
            </div>

            <div class="max-w-full overflow-x-auto pb-0.5">
                <span class="inline-flex rtl:flex-row-reverse rounded-xl shadow-xs bg-white border border-slate-200 overflow-hidden divide-x divide-slate-200">
                    {{-- Previous Page Link --}}
                    @if ($paginator->onFirstPage())
                        <span aria-disabled="true" aria-label="{{ __('pagination.previous') }}" class="inline-flex items-center justify-center px-2.5 py-2 text-xs font-medium text-slate-300 bg-slate-50 cursor-not-allowed">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center justify-center px-2.5 py-2 text-xs font-medium text-slate-600 bg-white hover:bg-slate-50 hover:text-[#063f5c] transition-colors" aria-label="{{ __('pagination.previous') }}">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @endif

                    {{-- Pagination Elements --}}
                    @foreach ($renderElements as $element)
                        {{-- "Three Dots" Separator --}}
                        @if (is_string($element))
                            <span aria-disabled="true" class="inline-flex items-center justify-center px-2.5 py-2 text-xs font-semibold text-slate-500 bg-white cursor-default">
                                {{ $element }}
                            </span>
                        @endif

                        {{-- Array Of Links --}}
                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <span aria-current="page" class="inline-flex items-center justify-center px-3 py-2 text-xs font-bold text-white bg-[#063f5c] cursor-default tabular-nums whitespace-nowrap">
                                        {{ $page }}
                                    </span>
                                @else
                                    <a href="{{ $url }}" class="inline-flex items-center justify-center px-3 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 hover:text-[#063f5c] transition-colors tabular-nums whitespace-nowrap" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">
                                        {{ $page }}
                                    </a>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    {{-- Next Page Link --}}
                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center justify-center px-2.5 py-2 text-xs font-medium text-slate-600 bg-white hover:bg-slate-50 hover:text-[#063f5c] transition-colors" aria-label="{{ __('pagination.next') }}">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @else
                        <span aria-disabled="true" aria-label="{{ __('pagination.next') }}" class="inline-flex items-center justify-center px-2.5 py-2 text-xs font-medium text-slate-300 bg-slate-50 cursor-not-allowed">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                            </svg>
                        </span>
                    @endif
                </span>
            </div>
        </div>
    </nav>
@endif
