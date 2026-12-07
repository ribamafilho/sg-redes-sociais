@extends('layouts.app')
@section('title', 'Editar lista')
@section('content')
<div class="page-head">
    <h1>Editar lista</h1>
    <a href="{{ route('publications.lists.index') }}">Voltar</a>
</div>
<section class="card">
    @include('publishing::lists._form', ['list' => $list, 'action' => route('publications.lists.update', $list), 'method' => 'PUT', 'button' => 'Salvar'])
</section>
@endsection
