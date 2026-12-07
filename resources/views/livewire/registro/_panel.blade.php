{{-- El histórico de una persona, al lado de la lista: buscar no debe hacer perder de
     vista el registro del día. --}}
<aside aria-label="Histórico de la persona">
    <x-tarjeta parte="2" class="lg:sticky lg:top-6">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-lg font-semibold leading-tight">{{ $persona->nombre() }}</p>
                <p @class([
                    'mt-0.5 font-mono text-xs',
                    'text-slate-500' => $persona->tieneDocumento(),
                    // Sin documento no es un detalle menor en un registro de accesos.
                    'text-alto' => ! $persona->tieneDocumento(),
                ])>
                    {{ $persona->documento() }}
                </p>
            </div>

            <x-boton
                     variante="secundario"
                     tamano="chico"
                     wire:click="cerrarPanel"
                     aria-label="Cerrar el histórico"
                     class="shrink-0"
                     >
                Cerrar
            </x-boton>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <x-etiqueta :tipo="$persona->tipo->value" />

            @if ($persona->ente)
                <span class="font-mono text-xs uppercase tracking-widest text-slate-500">
                    {{ $persona->ente->etiqueta() }}
                </span>
            @endif
        </div>

        {{-- De a una cédula: aquí sí se muestra el detalle, porque es una sola persona
             consultada a propósito, no un volcado de la lista completa. --}}
        <dl class="mt-3 space-y-1 text-sm">
            <div class="flex gap-2">
                <dt class="shrink-0 text-slate-500">Adscripción:</dt>
                <dd class="text-slate-700">{{ $persona->adscripcion() }}</dd>
            </div>

            @if ($persona->cargo)
                <div class="flex gap-2">
                    <dt class="shrink-0 text-slate-500">Cargo:</dt>
                    <dd class="text-slate-700">{{ $persona->cargo }}</dd>
                </div>
            @endif
        </dl>

        {{-- La ficha se muestra igual, pero se avisa: el registro no corrige datos de
             origen, y callarlo dejaría el error ahí para siempre. --}}
        @if ($persona->nombresRepitenApellidos())
            <p role="alert" class="mt-3 rounded border border-alto bg-alto-suave px-3 py-2 text-xs text-alto">
                Esta ficha trae los apellidos repetidos en el campo de nombres.
                Hay que corregirla en el listado de personal.
            </p>
        @endif

        {{-- Lo que la puerta anotó de esta persona, todas las notas, la más nueva arriba. --}}
        @if ($this->notasDelPanel->isNotEmpty())
            <h3 class="mt-5 border-t border-slate-200 pt-4 font-mono text-xs font-semibold uppercase tracking-widest text-invitado">
                Notas ({{ $this->notasDelPanel->count() }})
            </h3>

            <ul class="mt-3 max-h-72 divide-y divide-slate-100 overflow-y-auto">
                @foreach ($this->notasDelPanel as $nota)
                    <li wire:key="nota-panel-{{ $nota->id }}" class="flex gap-3 py-2">
                        <div class="min-w-0 flex-1">
                            <p class="whitespace-pre-line break-words text-sm text-slate-800">{{ $nota->texto }}</p>
                            <div class="mt-0.5 flex flex-wrap items-baseline justify-between gap-x-3 text-[11px] text-slate-500">
                                <span>
                                    Anotada por <strong class="font-semibold text-slate-700">{{ $nota->autor() }}</strong>
                                    · {{ $nota->created_at->format('d/m/Y h:i a') }}
                                </span>
                                @if ($nota->fueEditada())
                                    <span class="ml-auto italic text-slate-400">
                                        Editado {{ $nota->ediciones->last()->created_at->format('d/m h:i a') }}
                                    </span>
                                @endif
                            </div>
                            @if ($nota->estaQuitada())
                                <p class="mt-0.5 text-[11px] text-slate-400">
                                    Quitada de la puerta por <strong class="font-semibold">{{ $nota->quitada_usuario_nombre ?: 'Sin usuario' }}</strong>
                                    · {{ $nota->quitada_en->format('d/m/Y h:i a') }}
                                </p>
                            @endif

                            {{-- Cada cambio, con lo que decía antes: editar no borra lo anotado. --}}
                            @if ($nota->fueEditada())
                                <details class="mt-1.5 text-[11px] text-slate-500">
                                    <summary class="cursor-pointer select-none font-semibold text-invitado">
                                        Editada {{ $nota->ediciones->count() === 1 ? '1 vez' : $nota->ediciones->count().' veces' }} · ver cambios
                                    </summary>
                                    <ol class="mt-1.5 space-y-1.5 border-l-2 border-slate-200 pl-3">
                                        @foreach ($nota->ediciones as $edicion)
                                            <li wire:key="edicion-{{ $edicion->id }}">
                                                <span class="block">
                                                    Editada por <strong class="font-semibold text-slate-700">{{ $edicion->autor() }}</strong>
                                                    · {{ $edicion->created_at->format('d/m/Y h:i a') }}
                                                    @if ($edicion->fotos_agregadas > 0)
                                                        · añadió {{ $edicion->fotos_agregadas === 1 ? '1 foto' : $edicion->fotos_agregadas.' fotos' }}
                                                    @endif
                                                </span>
                                                @if ($edicion->texto_anterior !== $nota->textoTrasEsta($edicion))
                                                    <span class="block whitespace-pre-line break-words text-slate-600">Antes decía: «{{ $edicion->texto_anterior }}»</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ol>
                                </details>
                            @endif
                            @if ($nota->tieneFoto())
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($nota->fotos as $foto)
                                        <a href="{{ route('nota.foto', $foto) }}" target="_blank" rel="noopener"
                                           wire:key="panel-foto-{{ $foto->id }}"
                                           aria-label="Ver la foto {{ $loop->iteration }} en grande">
                                            <img src="{{ route('nota.foto', $foto) }}" alt="Foto {{ $loop->iteration }} de la nota"
                                                 loading="lazy" class="h-14 w-14 rounded object-cover ring-1 ring-slate-200">
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <h3 class="mt-5 border-t border-slate-200 pt-4 font-mono text-xs font-semibold uppercase tracking-widest text-slate-500">
            Histórico
        </h3>

        @if ($this->historico->isEmpty())
            <p class="mt-3 text-sm text-slate-500">Esta persona todavía no tiene movimientos.</p>
        @else
            <ul class="mt-3 max-h-96 divide-y divide-slate-100 overflow-y-auto">
                @foreach ($this->historico as $movimiento)
                    <li wire:key="hist-{{ $movimiento->id }}" class="flex items-center justify-between gap-3 py-2">
                        <span class="min-w-0">
                            <span class="block font-mono text-xs text-slate-500">
                                {{ $movimiento->fecha() }} · {{ $movimiento->hora() }}
                            </span>
                            {{-- Cómo se hizo: con qué vehículo, o a pie si así se marcó. --}}
                            @foreach ($movimiento->vehiculos as $vehiculo)
                                <span class="mt-1 flex items-center gap-1.5">
                                    <x-etiqueta :tipo="$vehiculo->tipo" tamano="chico" />
                                    <span class="font-mono text-xs font-semibold tracking-wider text-slate-700">{{ $vehiculo->placa }}</span>
                                </span>
                            @endforeach

                            @if (! $movimiento->tieneVehiculo() && $movimiento->aPie === true)
                                <span class="mt-1 block font-mono text-[10px] uppercase tracking-widest text-slate-400">A pie</span>
                            @endif
                        </span>
                        <x-etiqueta :tipo="$movimiento->sentido->value" />
                    </li>
                @endforeach
            </ul>

            <p class="mt-3 border-t border-slate-200 pt-3 text-xs text-slate-500">
                {{ $this->historico->count() }} movimientos registrados.
            </p>
        @endif
    </x-tarjeta>
</aside>
