<dialog id="dialogo-lote-personas">
    <h2>Acciones para varias personas</h2>
    <form id="form-lote-personas" class="campos" data-vista="{{ route('trabajadores.lotes.vista') }}"
        data-confirmar="{{ route('trabajadores.lotes.confirmar') }}" data-filtros="{{ json_encode($filtros) }}">
        @csrf
        <fieldset>
            <legend>Selección</legend>
            <label><input type="radio" name="seleccion" value="marcados" checked> <span id="lote-cantidad-marcada">Personas marcadas de esta página</span></label>
            <label><input type="radio" name="seleccion" value="todos"> Todas las {{ $trabajadores->total() }} personas de estos filtros</label>
        </fieldset>
        <label>Acción
            <select name="accion" required>
                <option value="">Elige una acción</option>
                @foreach($accionesLote as $clave => [$etiqueta])<option value="{{ $clave }}">{{ $etiqueta }}</option>@endforeach
            </select>
        </label>
        <label hidden>Empresa de destino
            <select name="empresa_id" disabled>
                <option value="">Elige una empresa</option>
                @foreach($empresas->where('is_active', true) as $empresa)<option value="{{ $empresa->id }}">{{ $empresa->nombre }}</option>@endforeach
            </select>
        </label>
        <label hidden>Turno
            <select name="turno_id" disabled>
                <option value="">Elige un turno</option>
                @foreach($turnos as $turno)
                    <option value="{{ $turno->id }}" data-empresa="{{ $turno->empresa_id }}">{{ $turno->nombre }} · {{ $empresas->firstWhere('id', $turno->empresa_id)?->nombre }}</option>
                @endforeach
            </select>
        </label>
        <label hidden>Fecha del turno <input type="date" name="fecha" min="{{ \App\Asistencia\TurnoVigente::hoy() }}" disabled></label>
        <label hidden>Fecha de reingreso <input type="date" name="fecha_ingreso" value="{{ \App\Asistencia\TurnoVigente::hoy() }}" min="{{ $ingresoDesde }}" max="{{ $ingresoHasta }}" disabled></label>
        <p class="error" role="alert"></p>
        <div id="vista-previa-lote" aria-live="polite"></div>
        <div class="guardar">
            <button type="submit" class="b">Revisar selección</button>
            <button type="button" class="b peligro" id="lote-confirmar" hidden>Confirmar lote</button>
            <button type="button" class="b claro" data-cerrar>Cancelar</button>
        </div>
    </form>
</dialog>
