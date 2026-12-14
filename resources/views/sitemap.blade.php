<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    @foreach (['terms', 'privacy'] as $page)
        <url><loc>{{ $baseUrl.route($page, absolute: false) }}</loc></url>
    @endforeach
</urlset>
