<?php

use App\Enums\FiltroPublico;
use App\Enums\StatusDisparo;
use App\Jobs\EnviarWhatsapp;
use App\Models\Contato;
use App\Models\Disparo;
use App\Models\Evento;
use App\Models\Inscrito;
use App\Services\DisparoEnvioService;
use Illuminate\Support\Facades\Queue;

// As mensagens só entram na fila: o envio pelo Chatwoot é testado em EnvioWhatsappAutomacaoTest.
beforeEach(function () {
    Queue::fake();
});

/**
 * Roda o que o agendador roda a cada minuto.
 */
function rodarAgendadorDeDisparos(): void
{
    app(DisparoEnvioService::class)->enviarDisparosAgendadosSeHouver();
}

/**
 * Cria um disparo para os eventos informados.
 *
 * @param  list<Evento>  $eventos
 */
function criarDisparo(array $eventos, array $sobrescrever = []): Disparo
{
    $disparo = Disparo::factory()->create($sobrescrever);
    $disparo->eventos()->attach(collect($eventos)->pluck('id'));

    return $disparo;
}

/**
 * IDs dos inscritos que entraram na fila.
 *
 * @return list<int>
 */
function inscritosNaFila(): array
{
    return Queue::pushed(EnviarWhatsapp::class)->map(fn (EnviarWhatsapp $job) => $job->inscrito->id)->sort()->values()->all();
}

test('envia para os inscritos dos eventos marcados e marca o disparo como concluído', function () {
    $eventoMarcado = Evento::factory()->create();
    $inscritos = Inscrito::factory()->count(2)->create(['evento_id' => $eventoMarcado->id]);
    // Inscrito de um evento que não foi marcado: não recebe.
    Inscrito::factory()->create();

    $disparo = criarDisparo([$eventoMarcado]);

    rodarAgendadorDeDisparos();

    expect(inscritosNaFila())->toBe($inscritos->pluck('id')->sort()->values()->all())
        ->and($disparo->refresh()->status)->toBe(StatusDisparo::Concluido);

    Queue::assertPushed(EnviarWhatsapp::class, fn (EnviarWhatsapp $job) => $job->mensagem->is($disparo->whatsappMensagem));
});

test('quem está inscrito em mais de um evento marcado recebe uma vez só, com a inscrição mais recente', function () {
    $contato = Contato::factory()->create();
    $eventoA = Evento::factory()->create();
    $eventoB = Evento::factory()->create();
    Inscrito::factory()->create(['evento_id' => $eventoA->id, 'contato_id' => $contato->id]);
    $inscricaoMaisRecente = Inscrito::factory()->create(['evento_id' => $eventoB->id, 'contato_id' => $contato->id]);

    criarDisparo([$eventoA, $eventoB]);

    rodarAgendadorDeDisparos();

    expect(inscritosNaFila())->toBe([$inscricaoMaisRecente->id]);
});

test('envia só para o público do filtro', function () {
    $evento = Evento::factory()->create();
    $pagante = Inscrito::factory()->pago()->create(['evento_id' => $evento->id]);
    Inscrito::factory()->create(['evento_id' => $evento->id]);

    criarDisparo([$evento], ['filtro' => FiltroPublico::Pagantes]);

    rodarAgendadorDeDisparos();

    expect(inscritosNaFila())->toBe([$pagante->id]);
});

test('não envia para quem não tem telefone válido', function () {
    $evento = Evento::factory()->create();
    $comTelefone = Inscrito::factory()->create(['evento_id' => $evento->id]);
    Inscrito::factory()->create([
        'evento_id' => $evento->id,
        'contato_id' => Contato::factory()->create(['telefone' => null])->id,
    ]);

    criarDisparo([$evento]);

    rodarAgendadorDeDisparos();

    expect(inscritosNaFila())->toBe([$comTelefone->id]);
});

test('o disparo agendado só é enviado quando chega o horário', function () {
    $this->freezeTime();

    $evento = Evento::factory()->create();
    Inscrito::factory()->create(['evento_id' => $evento->id]);
    $disparo = criarDisparo([$evento], ['agendado_para' => now()->addMinutes(10)]);

    rodarAgendadorDeDisparos();
    Queue::assertNothingPushed();
    expect($disparo->refresh()->status)->toBe(StatusDisparo::Agendado);

    $this->travel(10)->minutes();
    rodarAgendadorDeDisparos();
    Queue::assertPushedTimes(EnviarWhatsapp::class, 1);
});

test('não envia de novo um disparo concluído', function () {
    $evento = Evento::factory()->create();
    Inscrito::factory()->create(['evento_id' => $evento->id]);
    criarDisparo([$evento]);

    rodarAgendadorDeDisparos();
    rodarAgendadorDeDisparos();

    Queue::assertPushedTimes(EnviarWhatsapp::class, 1);
});

test('não envia rascunho', function () {
    $evento = Evento::factory()->create();
    Inscrito::factory()->create(['evento_id' => $evento->id]);
    $disparo = criarDisparo([$evento], ['status' => StatusDisparo::Rascunho]);

    rodarAgendadorDeDisparos();

    Queue::assertNothingPushed();
    expect($disparo->refresh()->status)->toBe(StatusDisparo::Rascunho);
});
