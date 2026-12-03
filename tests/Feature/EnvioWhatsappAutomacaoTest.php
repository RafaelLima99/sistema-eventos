<?php

use App\Enums\FiltroPublico;
use App\Enums\TipoGatilho;
use App\Jobs\EnviarWhatsappDaAutomacao;
use App\Models\Automacao;
use App\Models\Contato;
use App\Models\Evento;
use App\Models\Inscrito;
use App\Models\WhatsappMensagem;
use App\Services\AutomacaoEnvioService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

// Nenhum teste deste arquivo pode chamar uma API de verdade: chamada sem resposta fingida dá erro.
beforeEach(function () {
    Http::preventStrayRequests();
});

/**
 * Finge a Meta com o template "lembrete_pagamento_15min" aprovado (o mesmo da WhatsappMensagemFactory).
 */
function fingirTemplateAprovadoNaMeta(): void
{
    Http::fake([
        'graph.facebook.com/v24.0/123456/message_templates*' => Http::response(['data' => [[
            'id' => '1180239776',
            'name' => 'lembrete_pagamento_15min',
            'language' => 'pt_BR',
            'category' => 'UTILITY',
            'components' => [['type' => 'BODY', 'text' => 'Olá {{1}}! Sua vaga no {{2}} está reservada. Finalize: {{3}}']],
        ]]]),
    ]);
}

/**
 * Finge a API do Chatwoot. Cada chave é "MÉTODO caminho" (o caminho depois de /api/v1/accounts/1/).
 * Ex.: ['GET contacts/search' => Http::response([...])].
 *
 * @param  array<string, mixed>  $respostas
 */
function fingirChatwoot(array $respostas): void
{
    Http::fake(function (Request $request) use ($respostas) {
        if (! str_starts_with($request->url(), 'https://chatwoot.test/api/v1/accounts/1/')) {
            return null;
        }

        $caminho = Str::of($request->url())->after('/api/v1/accounts/1/')->before('?');

        return $respostas[$request->method().' '.$caminho] ?? null;
    });
}

/**
 * Resposta do Chatwoot ao enviar a mensagem.
 */
function mensagemEnviadaNoChatwoot(): mixed
{
    return Http::response(['id' => 999, 'message_type' => 'outgoing']);
}

/**
 * Cria um inscrito (Ana Silva, telefone (11) 98765-4321) no evento "Summit de Marketing", sem link de pagamento.
 */
function criarInscritoParaWhatsapp(array $dadosDoContato = []): Inscrito
{
    $evento = Evento::factory()->create(['titulo' => 'Summit de Marketing', 'link_pagamento' => null]);
    $contato = Contato::factory()->create(['nome' => 'Ana Silva', 'telefone' => '(11) 98765-4321', ...$dadosDoContato]);

    return Inscrito::factory()->create(['evento_id' => $evento->id, 'contato_id' => $contato->id]);
}

/**
 * Cria a automação de WhatsApp imediata ("Logo após a inscrição") no evento do inscrito e roda o envio.
 * A fila de teste é "sync": o job roda na hora.
 */
function enviarWhatsappImediato(Inscrito $inscrito): void
{
    Automacao::factory()->create([
        'evento_id' => $inscrito->evento_id,
        'minutos_disparo' => 0,
        'filtro' => FiltroPublico::SemFiltro,
    ]);

    app(AutomacaoEnvioService::class)->enviarMensagensImediatasSeHouver($inscrito, TipoGatilho::AposInscricao);
}

test('primeiro envio: o contato já existe no Chatwoot, usa a conversa mais recente dele e salva os IDs', function () {
    fingirTemplateAprovadoNaMeta();
    fingirChatwoot([
        'GET contacts/search' => Http::response(['payload' => [
            // Telefone parecido (mesmos 8 últimos dígitos, outro DDD): não é ele.
            ['id' => 9, 'phone_number' => '+5521987654321'],
            ['id' => 150, 'phone_number' => '+5511987654321'],
        ]]),
        'GET contacts/150/conversations' => Http::response(['payload' => [
            ['id' => 25, 'inbox_id' => 7],
            ['id' => 30, 'inbox_id' => 7],
            // Conversa de outra caixa de entrada (ex.: Instagram): não conta.
            ['id' => 31, 'inbox_id' => 99],
        ]]),
        'POST conversations/30/messages' => mensagemEnviadaNoChatwoot(),
    ]);

    $inscrito = criarInscritoParaWhatsapp();
    enviarWhatsappImediato($inscrito);

    expect($inscrito->contato->fresh())
        ->chatwoot_contato_id->toBe(150)
        ->chatwoot_conversa_id->toBe(30);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://chatwoot.test/api/v1/accounts/1/contacts/search?q=87654321'
        && $request->hasHeader('api_access_token', 'token-chatwoot'));

    // Sem link de pagamento no evento, a variável {{3}} vai como "-" (a Meta recusa variável vazia).
    Http::assertSent(fn (Request $request) => $request->url() === 'https://chatwoot.test/api/v1/accounts/1/conversations/30/messages'
        // Compara o JSON enviado: as variáveis precisam ir como objeto {"1": "Ana Silva", ...}.
        && $request->body() === json_encode([
            'content' => 'Olá Ana Silva! Sua vaga no Summit de Marketing está reservada. Finalize: -',
            'message_type' => 'outgoing',
            'template_params' => [
                'name' => 'lembrete_pagamento_15min',
                'category' => 'UTILITY',
                'language' => 'pt_BR',
                'processed_params' => ['body' => ['1' => 'Ana Silva', '2' => 'Summit de Marketing', '3' => '-']],
            ],
        ]));

    // Já existia: não cria contato nem conversa.
    Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/contacts'));
    Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/conversations'));
});

test('o contato não existe no Chatwoot: cria o contato e a conversa e salva os IDs', function () {
    fingirTemplateAprovadoNaMeta();
    fingirChatwoot([
        'GET contacts/search' => Http::response(['payload' => []]),
        'POST contacts' => Http::response(['payload' => ['contact' => ['id' => 25, 'phone_number' => '+5511987654321']]]),
        'GET contacts/25/conversations' => Http::response(['payload' => []]),
        'POST conversations' => Http::response(['id' => 40, 'inbox_id' => 7]),
        'POST conversations/40/messages' => mensagemEnviadaNoChatwoot(),
    ]);

    $inscrito = criarInscritoParaWhatsapp();
    enviarWhatsappImediato($inscrito);

    expect($inscrito->contato->fresh())
        ->chatwoot_contato_id->toBe(25)
        ->chatwoot_conversa_id->toBe(40);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://chatwoot.test/api/v1/accounts/1/contacts'
        && $request->data() === ['inbox_id' => 7, 'name' => 'Ana Silva', 'phone_number' => '+5511987654321']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://chatwoot.test/api/v1/accounts/1/conversations'
        && $request->data() === ['inbox_id' => 7, 'contact_id' => 25, 'source_id' => '5511987654321', 'status' => 'open']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://chatwoot.test/api/v1/accounts/1/conversations/40/messages');
});

test('com os IDs já salvos, só confere a conversa e envia, sem procurar o contato de novo', function () {
    fingirTemplateAprovadoNaMeta();
    fingirChatwoot([
        'GET conversations/30' => Http::response([
            'id' => 30,
            'inbox_id' => 7,
            'meta' => ['sender' => ['id' => 150, 'phone_number' => '+5511987654321']],
        ]),
        'POST conversations/30/messages' => mensagemEnviadaNoChatwoot(),
    ]);

    $inscrito = criarInscritoParaWhatsapp(['chatwoot_contato_id' => 150, 'chatwoot_conversa_id' => 30]);
    enviarWhatsappImediato($inscrito);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://chatwoot.test/api/v1/accounts/1/conversations/30/messages');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'contacts'));
});

test('envia só as variáveis que o template tem, mesmo com posições a mais ou vazias salvas na mensagem', function () {
    fingirTemplateAprovadoNaMeta();
    fingirChatwoot([
        'GET conversations/30' => Http::response([
            'id' => 30,
            'inbox_id' => 7,
            'meta' => ['sender' => ['id' => 150, 'phone_number' => '+5511987654321']],
        ]),
        'POST conversations/30/messages' => mensagemEnviadaNoChatwoot(),
    ]);

    $inscrito = criarInscritoParaWhatsapp(['chatwoot_contato_id' => 150, 'chatwoot_conversa_id' => 30]);

    // O template tem 3 variáveis; a mensagem foi salva com a 2 vazia e uma 4ª posição que sobrou.
    Automacao::factory()->create([
        'evento_id' => $inscrito->evento_id,
        'minutos_disparo' => 0,
        'filtro' => FiltroPublico::SemFiltro,
        'whatsapp_mensagem_id' => WhatsappMensagem::factory()->create([
            'variaveis_template' => [1 => 'nome_inscrito', 2 => null, 3 => 'nome_evento', 4 => 'local'],
        ])->id,
    ]);

    app(AutomacaoEnvioService::class)->enviarMensagensImediatasSeHouver($inscrito, TipoGatilho::AposInscricao);

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/conversations/30/messages')
        // Só as 3 do template: a 2 vazia vai como "-" e a 4ª posição não vai.
        && str_contains($request->body(), '"processed_params":{"body":{"1":"Ana Silva","2":"-","3":"Summit de Marketing"}}'));
});

test('Chatwoot reinstalado: a conversa salva não existe mais, então procura ou cria de novo e atualiza os IDs', function () {
    fingirTemplateAprovadoNaMeta();
    fingirChatwoot([
        'GET conversations/30' => Http::response(['error' => 'Resource could not be found'], 404),
        'GET contacts/search' => Http::response(['payload' => []]),
        'POST contacts' => Http::response(['payload' => ['contact' => ['id' => 25, 'phone_number' => '+5511987654321']]]),
        'GET contacts/25/conversations' => Http::response(['payload' => []]),
        'POST conversations' => Http::response(['id' => 2, 'inbox_id' => 7]),
        'POST conversations/2/messages' => mensagemEnviadaNoChatwoot(),
    ]);

    $inscrito = criarInscritoParaWhatsapp(['chatwoot_contato_id' => 150, 'chatwoot_conversa_id' => 30]);
    enviarWhatsappImediato($inscrito);

    expect($inscrito->contato->fresh())
        ->chatwoot_contato_id->toBe(25)
        ->chatwoot_conversa_id->toBe(2);

    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), 'conversations/30/messages'));
});

test('a conversa salva agora é de outra pessoa (IDs reaproveitados após reinstalar): não envia nela', function () {
    fingirTemplateAprovadoNaMeta();
    fingirChatwoot([
        'GET conversations/30' => Http::response([
            'id' => 30,
            'inbox_id' => 7,
            'meta' => ['sender' => ['id' => 150, 'phone_number' => '+5531999990000']],
        ]),
        // Contato criado pelo Chatwoot quando ela mandou mensagem primeiro: telefone sem o 9.
        'GET contacts/search' => Http::response(['payload' => [['id' => 8, 'phone_number' => '+551187654321']]]),
        'GET contacts/8/conversations' => Http::response(['payload' => [['id' => 12, 'inbox_id' => 7]]]),
        'POST conversations/12/messages' => mensagemEnviadaNoChatwoot(),
    ]);

    $inscrito = criarInscritoParaWhatsapp(['chatwoot_contato_id' => 150, 'chatwoot_conversa_id' => 30]);
    enviarWhatsappImediato($inscrito);

    expect($inscrito->contato->fresh())
        ->chatwoot_contato_id->toBe(8)
        ->chatwoot_conversa_id->toBe(12);

    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), 'conversations/30/messages'));
});

test('o agendador envia o WhatsApp da automação com tempo depois que o tempo passa, uma vez só', function () {
    Queue::fake();
    $this->freezeTime();

    $inscrito = criarInscritoParaWhatsapp();
    $automacao = Automacao::factory()->create([
        'evento_id' => $inscrito->evento_id,
        'minutos_disparo' => 15,
        'filtro' => FiltroPublico::SemFiltro,
    ]);

    // 10 minutos depois da inscrição: ainda não.
    $this->travel(10)->minutes();
    app(AutomacaoEnvioService::class)->enviarMensagensAgendadasSeHouver();
    Queue::assertNothingPushed();

    // 16 minutos depois: envia. Na rodada seguinte, não envia de novo.
    $this->travel(6)->minutes();
    app(AutomacaoEnvioService::class)->enviarMensagensAgendadasSeHouver();
    app(AutomacaoEnvioService::class)->enviarMensagensAgendadasSeHouver();

    Queue::assertPushedTimes(EnviarWhatsappDaAutomacao::class, 1);
    Queue::assertPushed(EnviarWhatsappDaAutomacao::class, fn (EnviarWhatsappDaAutomacao $job) => $job->automacao->is($automacao) && $job->inscrito->is($inscrito));
});

test('inscrito sem telefone válido não entra na fila do WhatsApp', function (?string $telefone) {
    Queue::fake();

    $inscrito = criarInscritoParaWhatsapp(['telefone' => $telefone]);
    enviarWhatsappImediato($inscrito);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('automacao_envios', 0);
})->with([
    'sem telefone' => [null],
    'número incompleto' => ['98765-4321'],
]);

test('o job falha (e a fila tenta de novo) se o template não estiver aprovado na Meta', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['data' => []])]);

    $inscrito = criarInscritoParaWhatsapp();
    $automacao = Automacao::factory()->create(['evento_id' => $inscrito->evento_id]);

    expect(fn () => EnviarWhatsappDaAutomacao::dispatchSync($automacao, $inscrito))
        ->toThrow(RuntimeException::class, 'O template "lembrete_pagamento_15min" não está aprovado na Meta.');

    Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), 'https://chatwoot.test'));
});

test('telefone no formato internacional', function (?string $telefone, ?string $esperado) {
    expect(Contato::factory()->make(['telefone' => $telefone])->telefoneNoFormatoInternacional())->toBe($esperado);
})->with([
    'celular com máscara' => ['(11) 98765-4321', '+5511987654321'],
    'fixo' => ['(11) 3456-7890', '+551134567890'],
    'já com o 55' => ['+55 11 98765-4321', '+5511987654321'],
    'incompleto' => ['98765-4321', null],
    'vazio' => [null, null],
]);
