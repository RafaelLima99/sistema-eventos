<?php

use App\Enums\StatusIngresso;
use App\Models\Evento;
use App\Models\Inscrito;
use App\Models\User;

/**
 * Totais que a dashboard mandou para a tela.
 *
 * @return array<string, int|float>
 */
function totaisDaDashboard(array $parametros = []): array
{
    return test()->get(route('dashboard', $parametros))->assertOk()->viewData('totais');
}

test('mostra o nome de quem está logado e os eventos no filtro', function () {
    $this->actingAs(User::factory()->create(['name' => 'Rafael']));
    Evento::factory()->create(['titulo' => 'Summit 2026']);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Bem-vindo de volta, Rafael')
        ->assertSee('Summit 2026');
});

test('conta inscritos, pagantes e não pagantes do evento', function () {
    criarUsuarioLogado();
    $evento = Evento::factory()->create();
    Inscrito::factory()->count(3)->create(['evento_id' => $evento->id, 'status_ingresso' => StatusIngresso::Pendente]);
    Inscrito::factory()->pago()->create(['evento_id' => $evento->id]);
    // Cortesia conta como inscrito, mas não como pagante nem como não pagante.
    Inscrito::factory()->create(['evento_id' => $evento->id, 'status_ingresso' => StatusIngresso::Cortesia]);

    expect(totaisDaDashboard(['evento' => $evento->id]))
        ->inscritos->toBe(5)
        ->pagantes->toBe(1)
        ->nao_pagantes->toBe(3);
});

test('ao abrir, mostra o evento mais recente já selecionado no filtro', function () {
    criarUsuarioLogado();
    $eventoAntigo = Evento::factory()->create(['data_evento' => '2026-05-10']);
    $eventoMaisRecente = Evento::factory()->create(['data_evento' => '2026-12-20']);
    Inscrito::factory()->count(2)->create(['evento_id' => $eventoAntigo->id]);
    Inscrito::factory()->create(['evento_id' => $eventoMaisRecente->id]);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('eventoEscolhidoId', $eventoMaisRecente->id)
        ->assertViewHas('totais', fn (array $totais) => $totais['inscritos'] === 1)
        ->assertSee('value="'.$eventoMaisRecente->id.'" selected', false);
});

test('não tem a opção "Todos os eventos"', function () {
    criarUsuarioLogado();
    Evento::factory()->create();

    $this->get(route('dashboard'))->assertDontSee('Todos os eventos');
});

test('com um evento escolhido, conta só os inscritos dele', function () {
    criarUsuarioLogado();
    $evento = Evento::factory()->create();
    Inscrito::factory()->pago()->create(['evento_id' => $evento->id]);
    Inscrito::factory()->count(2)->create();

    expect(totaisDaDashboard(['evento' => $evento->id]))
        ->inscritos->toBe(1)
        ->pagantes->toBe(1)
        ->nao_pagantes->toBe(0);
});

test('conta as inscrições e os pagamentos dos últimos 7 dias', function () {
    criarUsuarioLogado();
    $this->freezeTime();

    $evento = Evento::factory()->create();

    // Inscrito há 10 dias, pagou há 2: conta como pagamento recente, mas não como inscrição recente.
    $this->travel(-10)->days();
    $inscritoAntigo = Inscrito::factory()->create(['evento_id' => $evento->id]);
    $this->travelBack();
    $inscritoAntigo->update(['status_ingresso' => StatusIngresso::Pago, 'pago_em' => now()->subDays(2)]);

    // Inscrito há 3 dias, ainda não pagou.
    $this->travel(-3)->days();
    Inscrito::factory()->create(['evento_id' => $evento->id]);
    $this->travelBack();

    expect(totaisDaDashboard(['evento' => $evento->id]))
        ->inscritos->toBe(2)
        ->inscritos_recentes->toBe(1)
        ->pagantes_recentes->toBe(1)
        // O de 3 dias atrás, que ainda não pagou.
        ->nao_pagantes_recentes->toBe(1);
});

test('sem eventos cadastrados, mostra tudo zerado', function () {
    criarUsuarioLogado();

    expect(totaisDaDashboard())
        ->inscritos->toBe(0)
        ->pagantes->toBe(0)
        ->nao_pagantes->toBe(0);
});

test('visitante não acessa a dashboard', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});
