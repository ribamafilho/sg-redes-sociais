@extends('layouts.app')
@section('title', 'Política de Privacidade')
@section('content')
<article class="card legal">
    <h1>Política de Privacidade</h1>
    <p class="muted">Última atualização: {{ \Illuminate\Support\Carbon::parse('2026-12-07')->format('d/m/Y') }}</p>

    <p>Este sistema ("SG Redes Sociais") é uma ferramenta interna da SG Proteção Veicular para gerenciar a própria conta profissional do Instagram da empresa. Ele não é oferecido ao público e só pode ser acessado pelos administradores da SG.</p>

    <h2>Quais dados coletamos</h2>
    <p>Quando um administrador conecta a conta pelo Login do Facebook, o sistema recebe da Meta, pela API oficial:</p>
    <ul>
        <li>identificação, nome de usuário, foto e número de seguidores da conta profissional do Instagram da SG e da Página do Facebook ligada a ela;</li>
        <li>um token de acesso para consultar essa conta;</li>
        <li>as publicações da própria conta e suas métricas (alcance, visualizações, curtidas, comentários, compartilhamentos e salvamentos);</li>
        <li>métricas agregadas da conta, fornecidas pela Meta sem identificar pessoas.</li>
    </ul>

    <h2>Como usamos</h2>
    <p>Os dados são usados apenas para mostrar relatórios de desempenho da conta da SG aos seus administradores. Não vendemos, não compartilhamos e não usamos os dados para publicidade.</p>

    <h2>Onde ficam guardados</h2>
    <p>Os dados ficam no banco de dados do sistema, hospedado no Brasil. O token de acesso é guardado criptografado. Os dados são mantidos enquanto a conta estiver conectada.</p>

    <h2>Exclusão de dados</h2>
    <p>Para apagar os dados, veja as <a href="{{ route('legal.data-deletion') }}">instruções de exclusão de dados</a>.</p>

    <h2>Seus direitos (LGPD)</h2>
    <p>Você pode pedir acesso, correção ou exclusão dos seus dados pelo contato abaixo.</p>

    <h2>Contato</h2>
    <p>SG Proteção Veicular — <a href="https://sgprotecaoveicular.com.br">sgprotecaoveicular.com.br</a>{{ config('app.contact_email') ? ' — '.config('app.contact_email') : '' }}</p>
</article>
@endsection
