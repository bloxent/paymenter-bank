<div class="bx">
    @include('bxbank::kit')
    <p>{{ __('bxbank::t.how') }}</p>
    <div class="bx-row" style="align-items: start; gap: 1.25rem">
        <dl class="bx-list" style="flex: 1 1 17rem; min-width: 0">
            @foreach ($rows as $what => [$said, $copy])
                <div class="bx-row is-apart" x-data="{ done: false }"><div style="min-width: 0"><dt class="bx-quiet">{{ __("bxbank::t.$what") }}</dt><dd style="font-weight: 600; overflow-wrap: anywhere"><bdi>{{ $said }}</bdi></dd></div>
                    @if ($copy) <button type="button" class="bx-link" @click="navigator.clipboard?.writeText(@js((string) $copy)).then(() => { done = true; setTimeout(() => done = false, 2000) })" x-text="done ? @js(__('bxbank::t.copied')) : @js(__('bxbank::t.copy'))">{{ __('bxbank::t.copy') }}</button> @endif</div>
            @endforeach
            @if ($more) <div><p style="white-space: pre-line; overflow-wrap: anywhere">{{ $more }}</p></div> @endif
        </dl>
        @if ($picture) <figure style="width: 12.5rem"><div style="background: #fff; border-radius: var(--bx-small); padding: .5rem; line-height: 0" role="img" aria-label="{{ __('bxbank::t.scan') }}">{!! $picture !!}</div><figcaption class="bx-quiet" style="margin-top: .5rem">{{ __('bxbank::t.scan') }}</figcaption></figure> @endif
    </div>
    @if ($sent) <p class="bx-state is-wait">{{ __('bxbank::t.waiting', ['day' => $sent->at->isoFormat('LL')]) }}</p>
    @else <form method="post" action="{{ route('bxbank.sent', $invoice) }}" class="bx-stack">@csrf<p class="bx-quiet">{{ __('bxbank::t.after') }}</p><div class="bx-fit"><x-button.primary type="submit">{{ __('bxbank::t.sent') }}</x-button.primary></div></form> @endif
</div>
