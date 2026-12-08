@extends('layouts.app')

@section('title', 'Detalhes do evento')

@section('content')
<div class="page-title d-flex align-items-start gap-3 flex-wrap">
    <div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <h2 class="mb-0">{{ $evento->titulo }}</h2>
            <span class="badge-status {{ $evento->status->badgeClass() }}"><span class="b-dot"></span>{{ $evento->status->label() }}</span>
        </div>
    </div>
    <div class="actions ms-auto d-flex flex-wrap">
        {{-- ?evento= abre cada tela já filtrada por este evento. --}}
        <a href="{{ route('inscritos.index', ['evento' => $evento->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-people"></i>Inscritos</a>
        <a href="{{ route('automacoes.index', ['evento' => $evento->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-robot"></i>Automações</a>
        <a href="{{ route('presenca.index', ['evento' => $evento->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-qr-code-scan"></i>Presença</a>
        <a href="{{ route('eventos.edit', $evento) }}" class="btn btn-primary"><i class="bi bi-pencil"></i>Editar evento</a>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h3>Dados do evento</h3>
    </div>
    <div class="card-pad">
        <dl class="kv">
            <dt>Nome</dt><dd>{{ $evento->titulo }}</dd>
            <dt>Data</dt><dd>{{ $evento->data_evento->locale('pt_BR')->translatedFormat('d/m/Y (l)') }}</dd>
            <dt>Horário</dt><dd>{{ $evento->hora_inicio }}@if ($evento->hora_fim) às {{ $evento->hora_fim }}@endif</dd>
            <dt>Local</dt><dd>{{ $evento->local }}</dd>
            <dt>Endereço</dt><dd>@if ($evento->endereco){{ $evento->endereco }}, @endif{{ $evento->cidade }}/{{ $evento->uf->value }}</dd>
            <dt>Valor do ingresso</dt><dd>R$ {{ number_format($evento->preco_ingresso, 2, ',', '.') }}</dd>
            {{-- Capacidade: ainda não existe coluna no banco, será implementada futuramente.
            <dt>Capacidade</dt><dd>150 vagas</dd>
            --}}
            <dt>Link de inscrição</dt><dd>@if ($evento->link_inscricao)<a href="{{ $evento->link_inscricao }}" target="_blank" class="mono">{{ $evento->link_inscricao }}</a>@else — @endif</dd>
            <dt>Link de pagamento</dt><dd>@if ($evento->link_pagamento)<a href="{{ $evento->link_pagamento }}" target="_blank" class="mono">{{ $evento->link_pagamento }}</a>@else — @endif</dd>
        </dl>
    </div>
</div>

<div class="card mt-3">
    <div class="card-head">
        <h3>Integrações</h3>
    </div>
    <div class="card-pad">
        <label class="form-label" for="urlWebhookHotmart">URL do webhook da Hotmart</label>
        <div class="d-flex gap-2">
            <input type="text" id="urlWebhookHotmart" class="form-control form-control-sm mono" value="{{ $evento->urlWebhookHotmart() }}" readonly>
            <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap flex-shrink-0" onclick="navigator.clipboard.writeText(document.getElementById('urlWebhookHotmart').value)"><i class="bi bi-clipboard"></i>Copiar</button>
        </div>
        <div class="form-hint">Cole esta URL na plataforma de pagamento para que as compras inscrevam o contato neste evento automaticamente.</div>

        <label class="form-label mt-3" for="urlWebhookGreatpages">URL do webhook da Greatpages</label>
        <div class="d-flex gap-2">
            <input type="text" id="urlWebhookGreatpages" class="form-control form-control-sm mono" value="{{ $evento->urlWebhookGreatpages() }}" readonly>
            <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap flex-shrink-0" onclick="navigator.clipboard.writeText(document.getElementById('urlWebhookGreatpages').value)"><i class="bi bi-clipboard"></i>Copiar</button>
        </div>
        <div class="form-hint">Cole esta URL no webhook do formulário da landing page e preencha o campo "Token" com o token da Greatpages.</div>
    </div>
</div>
@endsection
