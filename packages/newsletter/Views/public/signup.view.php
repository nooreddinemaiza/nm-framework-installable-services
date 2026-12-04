<meta name="referrer" content="no-referrer">
@meta('csrf_token', $csrf_token ?? '')
@script('js', 'Toaster.js')
@script('js', 'api-client.js')
@cdn('scripts', '/dashboard/assets/scripts/form.js')
<section data-newsletter-signup aria-label="Newsletter">
    @cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-public.js')
    <button type="button" data-newsletter-open class="min-h-11 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white">
        S’abonner à la newsletter
    </button>
</section>
