@extends('propostas.base')
@php
    $brl = fn ($v, $casas = 2) => 'R$ '.number_format((float) $v, $casas, ',', '.');
    // Quatro casas só quando o preço usa mais de centavos.
    $unitario = fn (string $v) => $brl($v, str_ends_with($v, '00') ? 2 : 4);
@endphp
@section('corpo')
<h1>PROPOSTA COMERCIAL</h1>
<p><strong>Ao órgão:</strong> {{ $c->orgao->razao_social }}@if ($c->municipio_nome), {{ $c->municipio_nome }}/{{ $c->uf }}@endif</p>
<p><strong>{{ $c->modalidade_nome }}</strong>@if ($c->processo), processo {{ $c->processo }}@endif. Número no PNCP: {{ $c->numero_controle_pncp }}</p>
<p><strong>Objeto:</strong> {{ $c->objeto }}</p>

<h2>Proponente</h2>
<p>{{ $empresa['razao_social'] }}, CNPJ {{ \App\Support\CpfCnpj::formatar($empresa['cnpj']) }}<br>
{{ $empresa['endereco'] }}, {{ $empresa['cidade'] }}/{{ $empresa['uf'] }}, CEP {{ $empresa['cep'] }}<br>
Telefone {{ $empresa['telefone'] }}, e-mail {{ $empresa['email'] }}</p>

<h2>Preços</h2>
<table>
<thead><tr><th>Item</th><th>Descrição</th><th class="n">Quant.</th><th>Unidade</th><th class="n">Preço unitário</th><th class="n">Total</th></tr></thead>
<tbody>
@foreach ($itens as $i)
<tr><td>{{ $i['numero'] }}</td><td>{{ $i['descricao'] }}</td><td class="n">{{ rtrim(rtrim(number_format((float) $i['quantidade'], 4, ',', '.'), '0'), ',') }}</td><td>{{ $i['unidade'] }}</td><td class="n">{{ $unitario($i['preco']) }}</td><td class="n">{{ $brl($i['total']) }}</td></tr>
@endforeach
<tr><th colspan="5" class="n">Total</th><th class="n">{{ $brl($total) }}</th></tr>
</tbody>
</table>
<p style="margin-top: 6pt">Valor total: {{ $brl($total) }} ({{ $extenso }}).</p>

<h2>Condições</h2>
<p>Validade da proposta: {{ $proposta['validade_dias'] }} {{ $proposta['validade_dias'] == 1 ? 'dia' : 'dias' }}, contados da data de sua apresentação.</p>
@if ($proposta['prazo_execucao'] ?? null)<p>Prazo de execução: {{ $proposta['prazo_execucao'] }}.</p>@endif
<p>Os preços incluem todos os custos diretos e indiretos, tributos, encargos e despesas necessários à execução do objeto.</p>
@if ($proposta['observacao'] ?? null)<p>{!! nl2br(e($proposta['observacao'])) !!}</p>@endif
@if ($empresa['banco'] ?? null)<p>Dados bancários: {{ $empresa['banco'] }}{{ ($empresa['agencia'] ?? null) ? ', agência '.$empresa['agencia'] : '' }}{{ ($empresa['conta'] ?? null) ? ', conta '.$empresa['conta'] : '' }}.</p>@endif
@endsection
