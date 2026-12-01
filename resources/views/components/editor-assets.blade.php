@php
    use Illuminate\Foundation\Vite;
    use Noerd\Content\Support\AssetManifest;

    // Written by `npm run dev` inside app-modules/content — while the Vite dev
    // server runs, the editor is served from there instead of the asset route.
    $hotFile = base_path('public/vendor/content/hot');
@endphp

@if (file_exists($hotFile))
    {{ (clone app(Vite::class))->useHotFile($hotFile)->withEntryPoints([AssetManifest::SCRIPT_ENTRY]) }}
@else
    @foreach (AssetManifest::styleFiles() as $styleFile)
        <link rel="stylesheet" href="{{ route('content.asset', ['file' => $styleFile]) }}">
    @endforeach
    <script type="module" src="{{ route('content.asset', ['file' => AssetManifest::scriptFile()]) }}"></script>
@endif
