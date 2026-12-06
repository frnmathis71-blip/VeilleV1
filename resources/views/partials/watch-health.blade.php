@can('manage-watch')
    @php($warnings = app(\App\Services\WatchHealth::class)->warnings())
    @if ($warnings !== [])
        <section class="watch-alerts" role="alert" aria-label="Problèmes de la veille">
            <h2 class="font-semibold">La veille ne fonctionne pas entièrement</h2>
            <ul>
                @foreach ($warnings as $warning)
                    <li class="watch-alert-{{ $warning['level'] }}">
                        {{ $warning['message'] }}
                        @if ($warning['link'])<a href="{{ $warning['link'] }}" wire:navigate class="underline">Voir</a>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endcan
