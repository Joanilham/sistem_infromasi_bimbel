@props(['name', 'value' => '', 'placeholder' => 'Tulis di sini...'])

<div x-data="tinyMceEditor()" x-init="initTinyMce($refs.input)" class="mb-2">
    <div x-show="fallbackMode" x-cloak class="mb-2 flex items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-200">
        <span>Editor teks kaya gagal dimuat. Anda tetap dapat mengetik teks biasa di bawah ini.</span>
        <button type="button" @click="retryLoadEditor($refs.input)" class="shrink-0 rounded-md bg-amber-600 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-amber-700 transition-colors">
            Muat Ulang Editor
        </button>
    </div>
    <textarea
        name="{{ $name }}"
        x-ref="input"
        rows="8"
        placeholder="{{ $placeholder }}"
        class="w-full min-h-[200px] rounded-lg border border-slate-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3.5 py-2.5 text-sm text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
    >{!! \App\Helpers\HtmlSanitizer::clean($value) !!}</textarea>
</div>

@once
@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.3/tinymce.min.js" referrerpolicy="origin"></script>
<script src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-mml-chtml.js"></script>
<style>
.tox-tinymce { 
    border-radius: 0.5rem !important; 
    border: 1px solid #E2E8F0 !important; 
    box-shadow: none !important;
}
.dark .tox-tinymce { 
    border-color: #3F3F46 !important; 
}
.tox-tinymce--focused {
    border-color: #6366F1 !important;
    box-shadow: 0 0 0 1px #6366F1 !important;
}
.tox-tinymce svg, .tox-tinymce-aux svg { 
    display: inline !important; 
}
.tox .tox-tbtn {
    box-sizing: content-box !important;
}
</style>
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('tinyMceEditor', () => ({
        fallbackMode: false,

        initTinyMce(inputRef) {
            if (typeof window.tinymce === 'undefined') {
                this.fallbackMode = true;
                return;
            }

            this.fallbackMode = false;
            const isDark = document.documentElement.classList.contains('dark');

            try {
                window.tinymce.init({
                    target: inputRef,
                    min_height: 400,
                    promotion: false,
                    branding: false,
                    menubar: true,
                    toolbar_sticky: false,
                    skin: isDark ? 'oxide-dark' : 'oxide',
                    content_css: isDark ? 'dark' : 'default',
                    placeholder: inputRef.getAttribute('placeholder') || '{{ $placeholder }}',
                    plugins: [
                        'advlist', 'autolink', 'lists', 'link', 'image', 'charmap', 'preview',
                        'anchor', 'searchreplace', 'visualblocks', 'code', 'fullscreen',
                        'insertdatetime', 'media', 'table', 'wordcount', 'emoticons', 'directionality'
                    ],
                    toolbar1: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | forecolor backcolor | subscript superscript',
                    toolbar2: 'alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | ltr rtl | link image media table emoticons charmap | removeformat code fullscreen preview',
                    setup: function (editor) {
                        editor.on('change keyup', function () {
                            editor.save();
                            inputRef.dispatchEvent(new Event('input', { bubbles: true }));
                        });
                    }
                });
            } catch (err) {
                console.warn('TinyMCE initialization failed, falling back to plain textarea:', err);
                this.fallbackMode = true;
            }

            // Format mathjax on load for the rest of the page if needed
            if (window.MathJax && typeof window.MathJax.typesetPromise === 'function') {
                setTimeout(() => {
                    window.MathJax.typesetPromise().catch((err) => console.log(err));
                }, 500);
            }
        },

        retryLoadEditor(inputRef) {
            if (typeof window.tinymce !== 'undefined') {
                this.initTinyMce(inputRef);
                return;
            }

            const existing = document.querySelector('script[data-tinymce-retry="1"]');
            if (existing) existing.remove();

            const script = document.createElement('script');
            script.src = 'https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.3/tinymce.min.js';
            script.referrerPolicy = 'origin';
            script.dataset.tinymceRetry = '1';
            script.onload = () => this.initTinyMce(inputRef);
            script.onerror = () => { this.fallbackMode = true; };
            document.head.appendChild(script);
        }
    }));
});
</script>
@endpush
@endonce