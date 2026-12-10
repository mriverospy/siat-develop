@extends('layouts.base_layout')

@section('page-title', 'Descargar microdatos')

@section('layout_content')
<div class="row"><div class="col-md-8"><div class="panel panel-default">
    <div class="panel-heading"><h2>Descargar microdatos CSV</h2></div>
    <div class="panel-body">
        @if ($errors->any())<div class="alert alert-danger"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form action="{{ route('microdatos.descargar') }}" method="post">
            @csrf
            <div class="form-group"><label for="desde">Fecha desde</label><input class="form-control" type="date" id="desde" name="desde" value="{{ old('desde') }}" required></div>
            <div class="form-group"><label for="hasta">Fecha hasta</label><input class="form-control" type="date" id="hasta" name="hasta" value="{{ old('hasta') }}" required></div>
            <div class="form-group"><label for="departamento_id">Departamento</label><select class="form-control" id="departamento_id" name="departamento_id"><option value="">Todos</option>@foreach ($departamentos as $departamento)<option value="{{ $departamento->id }}" @selected(old('departamento_id') == $departamento->id)>{{ $departamento->nombre }}</option>@endforeach</select></div>
            <div class="form-group"><label for="distrito_id">Distrito</label><select class="form-control" id="distrito_id" name="distrito_id"><option value="">Todos</option>@foreach ($distritos as $distrito)<option value="{{ $distrito->id }}" data-departamento="{{ $distrito->departamento_id }}" @selected(old('distrito_id') == $distrito->id)>{{ $distrito->nombre }}</option>@endforeach</select></div>
            <button type="submit" class="btn btn-primary">Descargar ZIP</button>
        </form>
    </div>
</div></div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var dep = document.getElementById('departamento_id'), dist = document.getElementById('distrito_id');
    function actualizar() { Array.from(dist.options).forEach(function (o) { if (o.value) o.hidden = !dep.value || o.dataset.departamento !== dep.value; }); if (dist.selectedOptions[0] && dist.selectedOptions[0].hidden) dist.value = ''; }
    dep.addEventListener('change', actualizar); actualizar();
});
</script>
@endsection
