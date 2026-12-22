<!doctype html>
<html lang="pt-BR">
<body style="margin:0;padding:24px;background:#f4f6f5;font-family:Arial,sans-serif;color:#17231f">
<div style="max-width:640px;margin:auto;background:#fff;border-radius:10px;padding:28px">
    <h1 style="font-size:20px;margin:0 0 12px">{{ $mensagem->assunto }}</h1>
    <p style="margin:0 0 20px;line-height:1.5">{{ $mensagem->abertura }}</p>
    @foreach ($mensagem->secoes as $secao)
        <h2 style="font-size:15px;margin:24px 0 8px">{{ $secao['titulo'] }}</h2>
        @foreach ($secao['itens'] as $item)
            <div style="padding:12px 0;border-top:1px solid #dfe6e3">
                <a href="{{ $item['link'] }}" style="color:#0b6b4f;font-weight:bold">{{ $item['titulo'] }}</a>
                <div style="font-size:13px;color:#53615c;margin-top:4px">{{ $item['detalhe'] }}</div>
            </div>
        @endforeach
    @endforeach
</div>
</body>
</html>
