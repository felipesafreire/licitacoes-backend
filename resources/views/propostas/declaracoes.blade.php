@extends('propostas.base')
@section('corpo')
<h1>DECLARAÇÕES</h1>
<p><strong>Ao órgão:</strong> {{ $c->orgao->razao_social }}</p>
<p><strong>{{ $c->modalidade_nome }}</strong>@if ($c->processo), processo {{ $c->processo }}@endif. Número no PNCP: {{ $c->numero_controle_pncp }}</p>
<p style="margin: 12pt 0">{{ $empresa['razao_social'] }}, CNPJ {{ \App\Support\CpfCnpj::formatar($empresa['cnpj']) }}, por seu representante legal {{ $empresa['representante_nome'] }}, CPF {{ \App\Support\CpfCnpj::formatar($empresa['representante_cpf']) }}, declara, sob as penas da lei, que:</p>
@foreach ($declaracoes as $d)
<p style="margin-bottom: 9pt">{{ $loop->iteration }}. {{ $d->texto() }}</p>
@endforeach
@endsection
