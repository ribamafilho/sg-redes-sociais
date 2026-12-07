@extends('layouts.app')
@section('title', 'Exclusão de dados')
@section('content')
<article class="card legal">
    <h1>Instruções de exclusão de dados</h1>

    <p>O SG Redes Sociais guarda apenas os dados da conta profissional do Instagram da SG Proteção Veicular, conectada pelos administradores da empresa.</p>

    <h2>Como apagar os dados</h2>
    <ol>
        <li>Entre no sistema e abra <strong>Contas</strong>.</li>
        <li>Clique em <strong>Desconectar</strong> na conta. Todos os dados coletados dela (publicações, métricas e o token de acesso) são apagados na hora.</li>
        <li>Para também revogar o acesso na Meta, abra o Facebook em <strong>Configurações e privacidade &gt; Configurações &gt; Integrações empresariais</strong>, selecione o app e clique em <strong>Remover</strong>.</li>
    </ol>

    <p>Se preferir, peça a exclusão pelo contato do site <a href="https://sgprotecaoveicular.com.br">sgprotecaoveicular.com.br</a>{{ config('app.contact_email') ? ' ou pelo e-mail '.config('app.contact_email') : '' }}. O pedido é atendido em até 15 dias.</p>
</article>
@endsection
