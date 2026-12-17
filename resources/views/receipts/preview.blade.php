{{--
    The real print page in a frame, once per paper size, so the panel's styles cannot change how it looks. Scripts
    are blocked (nothing prints) and the frame grows to the receipt's height once the modal is visible.
--}}
@foreach ($pages as $page)
    <div
        wire:ignore
        wire:key="receipt-preview-{{ $loop->index }}-{{ md5($page['html']) }}"
        x-data="{
            fit() {
                const height = this.$refs.page.contentDocument?.body?.getBoundingClientRect().height;

                if (height) {
                    this.$refs.page.style.height = Math.ceil(height) + 'px';
                }
            },
        }"
        x-init="new ResizeObserver(() => fit()).observe($refs.page)"
        style="overflow-x: auto;"
    >
        <p class="tl-muted" style="margin-bottom: 6px; text-align: center;">{{ __('Paper width') }}: {{ $page['width'] }} mm</p>
        <div style="width: fit-content; margin: 0 auto; background: #fff; border: 1px solid #d1d5db;">
            <iframe
                x-ref="page"
                x-on:load="fit()"
                title="{{ __('Receipt preview') }}"
                scrolling="no"
                sandbox="allow-same-origin"
                srcdoc="{{ $page['html'] }}"
                style="display: block; width: {{ $page['width'] }}mm; height: 60mm; border: 0; color-scheme: light;"
            ></iframe>
        </div>
    </div>
@endforeach
