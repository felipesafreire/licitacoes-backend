<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<style>
@page { margin: 2cm 1.8cm; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; line-height: 1.45; color: #111; }
h1 { font-size: 14pt; text-align: center; margin: 0 0 14pt; }
h2 { font-size: 10.5pt; margin: 14pt 0 4pt; }
p { margin: 0 0 5pt; }
table { width: 100%; border-collapse: collapse; }
th, td { border: 0.5pt solid #888; padding: 4pt; vertical-align: top; text-align: left; }
th { background: #eee; }
thead { display: table-header-group; }
.n { text-align: right; white-space: nowrap; }
.assinatura { margin-top: 40pt; text-align: center; page-break-inside: avoid; }
.linha { width: 60%; margin: 0 auto 4pt; border-top: 0.7pt solid #111; }
</style>
</head>
<body>
@yield('corpo')
<p style="margin-top: 20pt">{{ $empresa['cidade'] }}/{{ $empresa['uf'] }}, {{ now()->locale('pt_BR')->translatedFormat('j \d\e F \d\e Y') }}.</p>
<div class="assinatura">
<div class="linha"></div>
{{ $empresa['representante_nome'] }}<br>{{ $empresa['representante_cargo'] }}, CPF {{ \App\Support\CpfCnpj::formatar($empresa['representante_cpf']) }}<br>{{ $empresa['razao_social'] }}
</div>
</body>
</html>
