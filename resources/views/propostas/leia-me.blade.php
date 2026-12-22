PROPOSTA PREPARADA PELO RADAR DE LICITAÇÕES
Nada foi enviado ao governo. O envio é feito por você, no portal da licitação.

Licitação: {!! $c->objeto !!}
Encerramento das propostas: {{ $c->data_encerramento?->format('d/m/Y H:i') ?? 'confira no edital' }} (horário de Brasília)
Portal: {!! $c->raw['usuarioNome'] ?? 'veja no edital' !!}
Endereço: {!! $c->link_origem ?: $c->linkPncp() !!}

PASSO A PASSO
1. Leia o edital. Se ele trouxer modelo próprio de proposta ou de declaração, use o modelo dele.
2. Confira preços, dados e declarações nos PDFs e assine. Muitos editais pedem assinatura digital.
3. Entre no portal com o login da empresa e localize esta licitação.
4. Digite o preço de cada item e marque as declarações que o portal mostrar.
5. Anexe só o que o edital pedir nesta etapa. Alguns portais proíbem identificar a empresa antes da disputa.
6. Envie, guarde o comprovante e mude a etapa no radar para "Proposta enviada".

DOCUMENTOS NESTE PACOTE
@forelse ($incluidos as $d)
- {!! $d !!}
@empty
Nenhum.
@endforelse

AINDA FALTAM (do checklist)
@forelse ($faltam as $d)
- {!! $d !!}
@empty
Nada. Confirme no edital.
@endforelse
