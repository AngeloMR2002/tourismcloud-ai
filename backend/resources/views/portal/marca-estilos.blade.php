{{-- Color de la empresa: sustituye la escala --color-primary-* del tema (los valores ya están validados como #rrggbb). --}}
@isset($marcaEmpresa)
    @if($marcaEmpresa->colorPrimario !== null)
        <style>
            :root {
                @foreach($marcaEmpresa->paleta() as $tono => $color)
                    --color-primary-{{ $tono }}: {{ $color }};
                @endforeach
            }
        </style>
    @endif
@endisset
